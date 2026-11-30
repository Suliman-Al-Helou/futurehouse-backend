<?php

namespace Tests\Feature\Console;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use App\Models\UserLessonProgress;
use App\Notifications\EngagementStallNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class CheckCourseEngagementCommandTest extends TestCase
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

    public function test_dispatches_notifications_only_for_not_started_at_risk_and_stalled(): void
    {
        Notification::fake();

        $course = Course::factory()->create();
        $section = Section::factory()->create(['course_id' => $course->id, 'order' => 1]);
        $lesson = Lesson::factory()->create(['section_id' => $section->id, 'order' => 1]);

        // Completed -> excluded
        $completed = User::factory()->create();
        Enrollment::factory()->approved()->create(['user_id' => $completed->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(20)]);
        $p1 = UserLessonProgress::create(['user_id' => $completed->id, 'lesson_id' => $lesson->id, 'watched_percent' => 100, 'completed' => true]);
        UserLessonProgress::where('id', $p1->id)->update(['updated_at' => now()->subDays(15)]);

        // Active -> excluded
        $active = User::factory()->create();
        Enrollment::factory()->approved()->create(['user_id' => $active->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(5)]);
        $p2 = UserLessonProgress::create(['user_id' => $active->id, 'lesson_id' => $lesson->id, 'watched_percent' => 50, 'completed' => false]);
        UserLessonProgress::where('id', $p2->id)->update(['updated_at' => now()->subDays(1)]);

        // Not Started -> notified
        $notStarted = User::factory()->create();
        Enrollment::factory()->approved()->create(['user_id' => $notStarted->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(2)]);

        // At Risk -> notified
        $atRisk = User::factory()->create();
        Enrollment::factory()->approved()->create(['user_id' => $atRisk->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(6)]);
        $p3 = UserLessonProgress::create(['user_id' => $atRisk->id, 'lesson_id' => $lesson->id, 'watched_percent' => 30, 'completed' => false]);
        UserLessonProgress::where('id', $p3->id)->update(['updated_at' => now()->subDays(5)]);

        // Stalled -> notified
        $stalled = User::factory()->create();
        Enrollment::factory()->approved()->create(['user_id' => $stalled->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(12)]);
        $p4 = UserLessonProgress::create(['user_id' => $stalled->id, 'lesson_id' => $lesson->id, 'watched_percent' => 20, 'completed' => false]);
        UserLessonProgress::where('id', $p4->id)->update(['updated_at' => now()->subDays(9)]);

        $this->artisan('courses:check-engagement')->assertExitCode(0);

        Notification::assertNothingSentTo($completed);
        Notification::assertNothingSentTo($active);
        Notification::assertSentTo($notStarted, EngagementStallNotification::class, fn ($n) => $n->engagementStatus === 'not_started');
        Notification::assertSentTo($atRisk, EngagementStallNotification::class, fn ($n) => $n->engagementStatus === 'at_risk');
        Notification::assertSentTo($stalled, EngagementStallNotification::class, fn ($n) => $n->engagementStatus === 'stalled');
    }

    public function test_deduplicates_notifications_for_same_course_and_status(): void
    {
        $course = Course::factory()->create();
        $section = Section::factory()->create(['course_id' => $course->id, 'order' => 1]);
        Lesson::factory()->create(['section_id' => $section->id, 'order' => 1]);

        $notStarted = User::factory()->create();
        Enrollment::factory()->approved()->create(['user_id' => $notStarted->id, 'course_id' => $course->id, 'enrolled_at' => now()->subDays(2)]);

        $this->artisan('courses:check-engagement')->assertExitCode(0);
        $this->artisan('courses:check-engagement')->assertExitCode(0);

        $this->assertEquals(1, $notStarted->notifications()->count());
    }
}
