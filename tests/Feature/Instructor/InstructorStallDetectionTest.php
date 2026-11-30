<?php

namespace Tests\Feature\Instructor;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use App\Models\UserLessonProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class InstructorStallDetectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-28 12:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createInstructorCourse(): array
    {
        $user = User::factory()->create();
        $user->assignRole('instructor');
        $instructor = $user->instructor ?? Instructor::create(['user_id' => $user->id, 'name' => $user->name]);
        $course = Course::factory()->create(['instructor_id' => $instructor->id]);
        $section = Section::factory()->create(['course_id' => $course->id, 'order' => 1]);

        $lesson1 = Lesson::factory()->create([
            'section_id' => $section->id,
            'order' => 1,
        ]);
        $lesson2 = Lesson::factory()->create([
            'section_id' => $section->id,
            'order' => 2,
        ]);

        return [$user, $instructor, $course, $lesson1, $lesson2];
    }

    public function test_unauthenticated_and_non_owner_cannot_access_stall_analytics(): void
    {
        [$ownerUser, , $course] = $this->createInstructorCourse();

        $this->getJson("/api/instructor/courses/{$course->id}/analytics/stall-detection")
            ->assertStatus(401);

        $student = User::factory()->create();
        $student->assignRole('student');
        $this->actingAs($student)
            ->getJson("/api/instructor/courses/{$course->id}/analytics/stall-detection")
            ->assertStatus(403);

        $otherInstructorUser = User::factory()->create();
        $otherInstructorUser->assignRole('instructor');
        $otherInstructorUser->instructor ?? Instructor::create(['user_id' => $otherInstructorUser->id, 'name' => $otherInstructorUser->name]);
        $this->actingAs($otherInstructorUser)
            ->getJson("/api/instructor/courses/{$course->id}/analytics/stall-detection")
            ->assertStatus(403);
    }

    public function test_classifies_engagement_states_and_computes_three_measurement_levels(): void
    {
        [$ownerUser, , $course, $lesson1, $lesson2] = $this->createInstructorCourse();

        // 1. Completed student (finished all lessons 30 days ago -> must stay Completed, not Stalled)
        $completedStudent = User::factory()->create(['name' => 'Completed Student']);
        $completedStudent->assignRole('student');
        Enrollment::factory()->approved()->create([
            'user_id' => $completedStudent->id,
            'course_id' => $course->id,
            'enrolled_at' => now()->subDays(40),
        ]);
        $p1 = UserLessonProgress::create([
            'user_id' => $completedStudent->id,
            'lesson_id' => $lesson1->id,
            'watched_percent' => 100,
            'completed' => true,
            'last_position' => 300,
        ]);
        UserLessonProgress::where('id', $p1->id)->update(['updated_at' => now()->subDays(30)]);

        $p2 = UserLessonProgress::create([
            'user_id' => $completedStudent->id,
            'lesson_id' => $lesson2->id,
            'watched_percent' => 100,
            'completed' => true,
            'last_position' => 300,
        ]);
        UserLessonProgress::where('id', $p2->id)->update(['updated_at' => now()->subDays(30)]);

        // 2. Not Started student (enrolled 2 days ago, 0 progress)
        $notStartedStudent = User::factory()->create(['name' => 'Not Started']);
        $notStartedStudent->assignRole('student');
        Enrollment::factory()->approved()->create([
            'user_id' => $notStartedStudent->id,
            'course_id' => $course->id,
            'enrolled_at' => now()->subDays(2),
        ]);

        // 3. Active student (last activity 2 days ago)
        $activeStudent = User::factory()->create(['name' => 'Active Student']);
        $activeStudent->assignRole('student');
        Enrollment::factory()->approved()->create([
            'user_id' => $activeStudent->id,
            'course_id' => $course->id,
            'enrolled_at' => now()->subDays(5),
        ]);
        $pActive = UserLessonProgress::create([
            'user_id' => $activeStudent->id,
            'lesson_id' => $lesson1->id,
            'watched_percent' => 50,
            'completed' => false,
            'last_position' => 120,
        ]);
        UserLessonProgress::where('id', $pActive->id)->update(['updated_at' => now()->subDays(2)]);

        // 4. At Risk student (enrolled 4 days ago, 0 progress -> > 3 days without starting)
        $atRiskStudent = User::factory()->create(['name' => 'At Risk Student']);
        $atRiskStudent->assignRole('student');
        Enrollment::factory()->approved()->create([
            'user_id' => $atRiskStudent->id,
            'course_id' => $course->id,
            'enrolled_at' => now()->subDays(4),
        ]);

        // 5. Stalled student (completed lesson 1, stopped at lesson 2 at 180s, 9 days ago)
        $stalledStudent = User::factory()->create(['name' => 'Stalled Student']);
        $stalledStudent->assignRole('student');
        Enrollment::factory()->approved()->create([
            'user_id' => $stalledStudent->id,
            'course_id' => $course->id,
            'enrolled_at' => now()->subDays(15),
        ]);
        $pStalled1 = UserLessonProgress::create([
            'user_id' => $stalledStudent->id,
            'lesson_id' => $lesson1->id,
            'watched_percent' => 100,
            'completed' => true,
            'last_position' => 300,
        ]);
        UserLessonProgress::where('id', $pStalled1->id)->update(['updated_at' => now()->subDays(10)]);

        $pStalled2 = UserLessonProgress::create([
            'user_id' => $stalledStudent->id,
            'lesson_id' => $lesson2->id,
            'watched_percent' => 40,
            'completed' => false,
            'last_position' => 180,
        ]);
        UserLessonProgress::where('id', $pStalled2->id)->update(['updated_at' => now()->subDays(9)]);

        $response = $this->actingAs($ownerUser)
            ->getJson("/api/instructor/courses/{$course->id}/analytics/stall-detection")
            ->assertStatus(200)
            ->assertJsonPath('summary.completed', 1)
            ->assertJsonPath('summary.not_started', 1)
            ->assertJsonPath('summary.active', 1)
            ->assertJsonPath('summary.at_risk', 1)
            ->assertJsonPath('summary.stalled', 1);

        // Student-level: only At Risk and Stalled students appear in drop-off list
        $students = $response->json('students.data');
        $this->assertCount(2, $students);

        $stalledRow = collect($students)->firstWhere('student_id', $stalledStudent->id);
        $this->assertEquals('stalled', $stalledRow['engagement_status']);
        $this->assertEquals(9, $stalledRow['days_inactive']);
        $this->assertEquals($lesson2->id, $stalledRow['drop_off_lesson_id']);

        $atRiskRow = collect($students)->firstWhere('student_id', $atRiskStudent->id);
        $this->assertEquals('at_risk', $atRiskRow['engagement_status']);
        $this->assertEquals(4, $atRiskRow['days_inactive']);
        $this->assertEquals($lesson1->id, $atRiskRow['drop_off_lesson_id']);

        // Lesson-level & Video timestamp-level
        $lessons = collect($response->json('lessons'));
        $l2 = $lessons->firstWhere('lesson_id', $lesson2->id);
        $this->assertEquals(1, $l2['drop_off_count']);
        $this->assertEquals(180, $l2['avg_drop_off_seconds']);
    }
}
