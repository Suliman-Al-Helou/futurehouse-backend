<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\Task;
use App\Models\TaskAttempt;
use App\Models\User;
use App\Models\UserLessonProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class StudentDashboardStatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_counts_only_approved_enrollments_and_fully_completed_courses(): void
    {
        $user = User::factory()->create();

        [$done, $doneLessons] = $this->courseWithLessons(2);
        [$partial, $partialLessons] = $this->courseWithLessons(2);
        [$pending] = $this->courseWithLessons(1);

        Enrollment::create(['user_id' => $user->id, 'course_id' => $done->id, 'status' => 'approved']);
        Enrollment::create(['user_id' => $user->id, 'course_id' => $partial->id, 'status' => 'approved']);
        Enrollment::create(['user_id' => $user->id, 'course_id' => $pending->id, 'status' => 'pending']);

        foreach ([...$doneLessons, $partialLessons[0]] as $lesson) {
            UserLessonProgress::create([
                'user_id' => $user->id,
                'lesson_id' => $lesson->id,
                'watched_percent' => 100,
                'last_position' => 0,
                'completed' => true,
            ]);
        }

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/dashboard/stats')
            ->assertOk()
            ->assertJsonMissingPath('data') // not wrapped
            ->assertJsonPath('stats.enrolled_courses', 2)
            ->assertJsonPath('stats.completed_courses', 1)
            ->assertJsonPath('stats.completed_lessons', 3)
            ->assertJsonPath('stats.learning_hours', 1); // 3 * 600s = 1800s -> rounds to 1h (not 3*30min=2h)
    }

    public function test_computes_learning_hours_from_actual_lesson_durations(): void
    {
        $user = User::factory()->create();
        $course = Course::create(['title' => 'c', 'description' => 'd', 'level' => 'beginner', 'status' => 'published']);
        $section = Section::create(['course_id' => $course->id, 'title' => 's', 'order' => 1]);
        $shortLesson = Lesson::create(['section_id' => $section->id, 'title' => 'short', 'order' => 1, 'duration' => 300]); // 5m
        $longLesson = Lesson::create(['section_id' => $section->id, 'title' => 'long', 'order' => 2, 'duration' => 6900]); // 115m

        foreach ([$shortLesson, $longLesson] as $lesson) {
            UserLessonProgress::create([
                'user_id' => $user->id,
                'lesson_id' => $lesson->id,
                'watched_percent' => 100,
                'last_position' => 0,
                'completed' => true,
            ]);
        }

        // Total duration: 7200s = 2h (old hardcoded 30m/lesson estimate returned 1h).
        $this->actingAs($user, 'sanctum')
            ->getJson('/api/dashboard/stats')
            ->assertOk()
            ->assertJsonPath('stats.completed_lessons', 2)
            ->assertJsonPath('stats.learning_hours', 2);
    }

    public function test_bounds_exam_results_to_latest_50_while_pass_rate_uses_all_attempts(): void
    {
        $user = User::factory()->create();
        [, $lessons] = $this->courseWithLessons(1);
        $task = Task::create([
            'lesson_id' => $lessons[0]->id,
            'questions' => [['id' => 'q1', 'text' => 'Q', 'type' => 'mcq', 'options' => ['a', 'b'], 'correct' => 'a']],
            'pass_percentage' => 50,
        ]);

        // 5 old failed attempts + 50 recent passed attempts = 55 total (91% pass rate).
        for ($i = 0; $i < 5; $i++) {
            $attempt = TaskAttempt::create([
                'user_id' => $user->id,
                'task_id' => $task->id,
                'score' => 20,
                'passed' => false,
                'answers' => ['q1' => 'b'],
            ]);
            $attempt->timestamps = false;
            $attempt->created_at = now()->subDays(10)->addMinutes($i);
            $attempt->save();
        }

        for ($i = 0; $i < 50; $i++) {
            $attempt = TaskAttempt::create([
                'user_id' => $user->id,
                'task_id' => $task->id,
                'score' => 100,
                'passed' => true,
                'answers' => ['q1' => 'a'],
            ]);
            $attempt->timestamps = false;
            $attempt->created_at = now()->subHours(2)->addMinutes($i);
            $attempt->save();
        }

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/dashboard/stats')
            ->assertOk()
            ->assertJsonCount(50, 'exam_results')
            ->assertJsonPath('pass_rate', 91);

        $this->assertTrue(collect($response->json('exam_results'))->every(fn (array $row): bool => $row['passed'] === true));
    }

    /** @return array{0: Course, 1: list<Lesson>} */
    private function courseWithLessons(int $count): array
    {
        $course = Course::create(['title' => 't', 'description' => 'd', 'level' => 'beginner', 'status' => 'published']);
        $section = Section::create(['course_id' => $course->id, 'title' => 's', 'order' => 1]);

        $lessons = [];
        for ($i = 1; $i <= $count; $i++) {
            $lessons[] = Lesson::create(['section_id' => $section->id, 'title' => "l{$i}", 'order' => $i, 'duration' => 600]);
        }

        return [$course, $lessons];
    }
}
