<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use App\Models\UserLessonProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MyCoursesAndInProgressEdgeTest extends TestCase
{
    use RefreshDatabase;

    public function test_continue_learning_orders_accessible_unfinished_lessons_and_isolates_students(): void
    {
        $student = User::factory()->student()->create();
        $first = Section::factory()->for(Course::factory()->free())->create();
        $second = Section::factory()->for(Course::factory()->free())->create();
        $older = Lesson::factory()->for($first)->create(['order' => 1]);
        $locked = Lesson::factory()->for($first)->create(['order' => 2]);
        $recent = Lesson::factory()->for($second)->create(['order' => 1]);
        $done = Lesson::factory()->for($second)->create(['order' => 2]);

        foreach ([$older, $recent, $locked, $done] as $lesson) {
            UserLessonProgress::create([
                'user_id' => $student->id,
                'lesson_id' => $lesson->id,
                'watched_percent' => $lesson === $done ? 100 : 25,
                'completed' => $lesson === $done,
            ]);
            $this->travel(1)->minutes();
        }

        Sanctum::actingAs(User::factory()->student()->create());
        $this->getJson('/api/lessons/in-progress')->assertOk()->assertJsonCount(0);
        Sanctum::actingAs($student);
        $response = $this->getJson('/api/lessons/in-progress')->assertOk();
        $this->assertSame([$recent->id, $older->id], $response->collect()->pluck('id')->all());
    }

    public function test_list_matches_watch_policy_across_sections_and_after_enrollment_is_revoked(): void
    {
        $student = User::factory()->student()->create();
        Sanctum::actingAs($student);
        $course = Course::factory()->create(['is_public' => false, 'price' => 99]);
        $enrollment = Enrollment::create([
            'course_id' => $course->id, 'user_id' => $student->id,
            'status' => 'approved', 'enrolled_at' => now(),
        ]);
        $first = Section::factory()->for($course)->create(['order' => 1]);
        $second = Section::factory()->for($course)->create(['order' => 2]);
        $previous = Lesson::factory()->for($first)->create(['order' => 1]);
        $current = Lesson::factory()->for($second)->create(['order' => 1]);
        $preview = Lesson::factory()->for($second)->preview()->create(['order' => 2]);
        foreach ([$previous, $current, $preview] as $lesson) {
            UserLessonProgress::create([
                'user_id' => $student->id, 'lesson_id' => $lesson->id,
                'completed' => $lesson === $previous, 'watched_percent' => $lesson === $previous ? 100 : 15,
            ]);
        }

        foreach (['approved', 'rejected'] as $status) {
            $enrollment->update(['status' => $status]);
            $expected = collect([$current, $preview])
                ->filter(fn ($lesson) => $student->can('watchLesson', [$course, $lesson]))->pluck('id')->all();
            $result = $this->getJson('/api/lessons/in-progress')->assertOk();
            $this->assertEqualsCanonicalizing($expected, $result->collect()->pluck('id')->all());
        }
    }

    public function test_in_progress_includes_playback_position_and_duration_seconds(): void
    {
        $student = User::factory()->student()->create();
        $timed = Lesson::factory()->for(Section::factory()->for(Course::factory()->free()))->create(['order' => 1, 'duration' => 600]);
        $untimed = Lesson::factory()->for(Section::factory()->for(Course::factory()->free()))->create(['order' => 1, 'duration' => 0]);

        UserLessonProgress::create([
            'user_id' => $student->id,
            'lesson_id' => $untimed->id,
            'watched_percent' => 30,
            'last_position' => 0,
            'completed' => false,
        ]);
        $this->travel(1)->minutes();
        UserLessonProgress::create([
            'user_id' => $student->id,
            'lesson_id' => $timed->id,
            'watched_percent' => 65,
            'last_position' => 120,
            'completed' => false,
        ]);

        Sanctum::actingAs($student);

        $this->getJson('/api/lessons/in-progress')
            ->assertOk()
            ->assertJsonPath('0.id', $timed->id)
            ->assertJsonPath('0.watched_percent', 65)
            ->assertJsonPath('0.last_position', 120)
            ->assertJsonPath('0.duration_seconds', 600)
            ->assertJsonPath('1.id', $untimed->id)
            ->assertJsonPath('1.last_position', 0)
            ->assertJsonPath('1.duration_seconds', 0);
    }

    public function test_in_progress_includes_nullable_course_cover_image(): void
    {
        $student = User::factory()->student()->create();
        $withCover = Course::factory()->free()->create(['cover_image' => 'https://cdn.example.com/cover.jpg']);
        $withoutCover = Course::factory()->free()->create(['cover_image' => null]);

        $lessonWithCover = Lesson::factory()->for(Section::factory()->for($withCover))->create(['order' => 1]);
        $lessonWithoutCover = Lesson::factory()->for(Section::factory()->for($withoutCover))->create(['order' => 1]);

        UserLessonProgress::create([
            'user_id' => $student->id,
            'lesson_id' => $lessonWithoutCover->id,
            'watched_percent' => 20,
            'completed' => false,
        ]);
        $this->travel(1)->minutes();
        UserLessonProgress::create([
            'user_id' => $student->id,
            'lesson_id' => $lessonWithCover->id,
            'watched_percent' => 45,
            'completed' => false,
        ]);

        Sanctum::actingAs($student);

        $this->getJson('/api/lessons/in-progress')
            ->assertOk()
            ->assertJsonPath('0.id', $lessonWithCover->id)
            ->assertJsonPath('0.course.cover_image', 'https://cdn.example.com/cover.jpg')
            ->assertJsonPath('1.id', $lessonWithoutCover->id)
            ->assertJsonPath('1.course.cover_image', null);
    }

    public function test_revoked_paid_enrollment_removes_unfinished_lesson(): void
    {
        $student = User::factory()->student()->create();
        $course = Course::factory()->create(['is_public' => false, 'price' => 99]);
        $lesson = Lesson::factory()->for(Section::factory()->for($course))->create(['order' => 1]);
        $enrollment = Enrollment::create([
            'user_id' => $student->id, 'course_id' => $course->id,
            'status' => 'approved', 'enrolled_at' => now(),
        ]);
        Sanctum::actingAs($student);
        $this->postJson("/api/lessons/{$lesson->id}/progress", [
            'watched_percent' => 25, 'last_position' => 15,
        ])->assertOk();
        $this->getJson('/api/lessons/in-progress')->assertOk()->assertJsonPath('0.id', $lesson->id);

        $enrollment->delete();

        $this->getJson('/api/lessons/in-progress')->assertOk()->assertJsonCount(0);
    }

    public function test_edge_free_course_with_progress_appears_in_my_courses_and_supports_free_paid_filter(): void
    {
        $student = User::factory()->student()->create();

        $freeCourse = Course::create([
            'title' => 'Free Next.js Course',
            'description' => 'Free course',
            'status' => 'published',
            'is_public' => true,
            'price' => 0,
        ]);
        $freeSection = Section::create(['course_id' => $freeCourse->id, 'title' => 'S1', 'order' => 1]);
        $freeLesson = Lesson::create([
            'section_id' => $freeSection->id,
            'title' => 'L1',
            'order' => 1,
            'is_published' => true,
            'duration' => 100,
        ]);

        Sanctum::actingAs($student);

        // Student started watching free course via the write path (POST /api/lessons/{id}/progress)
        $this->postJson("/api/lessons/{$freeLesson->id}/progress", [
            'watched_percent' => 25,
            'last_position' => 25,
        ])->assertOk();

        $paidCourse = Course::create([
            'title' => 'Paid Laravel Course',
            'description' => 'Paid course',
            'status' => 'published',
            'is_public' => false,
            'price' => 99,
        ]);
        Enrollment::create([
            'user_id' => $student->id,
            'course_id' => $paidCourse->id,
            'status' => 'approved',
            'enrolled_at' => now(),
        ]);

        // Both courses appear in /api/my-courses
        $this->getJson('/api/my-courses')
            ->assertOk()
            ->assertJsonCount(2);

        // Filter: type=free
        $this->getJson('/api/my-courses?type=free')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.course.id', $freeCourse->id);

        // Filter: type=paid
        $this->getJson('/api/my-courses?type=paid')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.course.id', $paidCourse->id);

        // Continue learning includes the unfinished free lesson
        $this->getJson('/api/lessons/in-progress')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $freeLesson->id);
    }

    public function test_my_courses_does_not_create_enrollment_for_free_course_with_only_progress(): void
    {
        $student = User::factory()->student()->create();

        $freeCourse = Course::create([
            'title' => 'Free Read-Only Guard Course',
            'description' => 'Free course',
            'status' => 'published',
            'is_public' => true,
            'price' => 0,
        ]);
        $section = Section::create(['course_id' => $freeCourse->id, 'title' => 'S1', 'order' => 1]);
        $lesson = Lesson::create([
            'section_id' => $section->id,
            'title' => 'L1',
            'order' => 1,
            'is_published' => true,
            'duration' => 100,
        ]);

        // Seed progress directly without going through the write path
        UserLessonProgress::create([
            'user_id' => $student->id,
            'lesson_id' => $lesson->id,
            'watched_percent' => 10,
            'last_position' => 10,
            'completed' => false,
        ]);

        Sanctum::actingAs($student);

        $this->getJson('/api/my-courses')
            ->assertOk()
            ->assertJsonCount(0);

        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_my_courses_returns_student_enrollment_resource_shape_without_leaking_internal_fields(): void
    {
        $student = User::factory()->student()->create();

        $course = Course::create([
            'title' => 'Resource Shape Course',
            'description' => 'Internal description should not leak',
            'cover_image' => 'https://example.com/cover.jpg',
            'status' => 'published',
            'is_public' => false,
            'price' => 50,
            'total_duration' => 120,
            'students_count' => 7,
            'what_you_learn' => ['Item 1'],
            'requirements' => ['Req 1'],
            'target_audience' => ['Devs'],
        ]);
        $section = Section::create(['course_id' => $course->id, 'title' => 'S1', 'order' => 1]);
        $lesson = Lesson::create([
            'section_id' => $section->id,
            'title' => 'L1',
            'order' => 1,
            'is_published' => true,
            'duration' => 60,
        ]);

        Enrollment::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'approved',
            'enrolled_at' => now(),
        ]);

        Sanctum::actingAs($student);

        $response = $this->getJson('/api/my-courses')->assertOk();

        $payload = $response->json();
        $this->assertIsArray($payload);
        $this->assertCount(1, $payload);

        $item = $payload[0];
        $this->assertSame(
            ['id', 'course_id', 'status', 'enrolled_at', 'created_at', 'course'],
            array_keys($item)
        );
        $this->assertSame(
            ['id', 'title', 'cover_image', 'total_duration', 'students_count', 'next_lesson_id'],
            array_keys($item['course'])
        );
        $this->assertSame($lesson->id, $item['course']['next_lesson_id']);

        foreach (['user_id', 'deleted_at', 'updated_at', 'user'] as $forbidden) {
            $this->assertArrayNotHasKey($forbidden, $item);
        }
        foreach (['description', 'what_you_learn', 'requirements', 'target_audience', 'price', 'status'] as $forbiddenCourseKey) {
            $this->assertArrayNotHasKey($forbiddenCourseKey, $item['course']);
        }
    }
}
