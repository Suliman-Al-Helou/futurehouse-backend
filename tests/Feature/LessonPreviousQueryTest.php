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
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class LessonPreviousQueryTest extends TestCase
{
    use RefreshDatabase;

    public function test_previous_lesson_executes_single_query_when_section_is_loaded(): void
    {
        $course = Course::factory()->create(['status' => 'published']);
        $section1 = Section::factory()->create(['course_id' => $course->id, 'order' => 1]);
        $section2 = Section::factory()->create(['course_id' => $course->id, 'order' => 2]);

        $lesson1 = Lesson::factory()->create(['section_id' => $section1->id, 'order' => 1]);
        $lesson2 = Lesson::factory()->create(['section_id' => $section1->id, 'order' => 2]);
        $lesson3 = Lesson::factory()->create(['section_id' => $section2->id, 'order' => 1]);

        $lesson3->load('section');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $previous = $lesson3->previousLesson();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertNotNull($previous);
        $this->assertSame($lesson2->id, $previous->id);
        $this->assertCount(
            1,
            $queries,
            'Lesson::previousLesson() executed '.count($queries).' queries; expected 1 single query.'
        );
        $this->assertNotSame($lesson1->id, $previous->id);
    }

    public function test_lesson_show_endpoint_avoids_redundant_previous_lesson_queries(): void
    {
        $student = User::factory()->student()->create();
        $course = Course::factory()->create(['status' => 'published', 'is_public' => false, 'price' => 100]);
        $section1 = Section::factory()->create(['course_id' => $course->id, 'order' => 1]);
        $section2 = Section::factory()->create(['course_id' => $course->id, 'order' => 2]);

        $lesson1 = Lesson::factory()->create(['section_id' => $section1->id, 'order' => 1, 'is_published' => true]);
        $lesson2 = Lesson::factory()->create(['section_id' => $section2->id, 'order' => 1, 'is_published' => true]);

        Enrollment::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'approved',
        ]);

        UserLessonProgress::create([
            'user_id' => $student->id,
            'lesson_id' => $lesson1->id,
            'watched_percent' => 100,
            'last_position' => 100,
            'completed' => true,
        ]);

        Sanctum::actingAs($student);
        $student->hasRole('student');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->getJson("/api/lessons/{$lesson2->id}");

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk();
        $this->assertLessThanOrEqual(
            7,
            count($queries),
            'GET /api/lessons/{id} executed '.count($queries).' queries, exceeding optimized budget of 7.'
        );
    }

    public function test_previous_lesson_for_first_lesson_returns_null_in_single_query(): void
    {
        $course = Course::factory()->create(['status' => 'published']);
        $section = Section::factory()->create(['course_id' => $course->id, 'order' => 1]);
        $firstLesson = Lesson::factory()->create(['section_id' => $section->id, 'order' => 1]);
        Lesson::factory()->create(['section_id' => $section->id, 'order' => 2]);

        $firstLesson->load('section');

        DB::flushQueryLog();
        DB::enableQueryLog();

        $previous = $firstLesson->previousLesson();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertNull($previous);
        $this->assertCount(1, $queries);
    }

    public function test_previous_lesson_breaks_ties_deterministically_when_orders_match(): void
    {
        $course = Course::factory()->create(['status' => 'published']);
        $section1 = Section::factory()->create(['course_id' => $course->id, 'order' => 0]);
        $section2 = Section::factory()->create(['course_id' => $course->id, 'order' => 0]);

        $s1Lesson1 = Lesson::factory()->create(['section_id' => $section1->id, 'order' => 0]);
        $s1Lesson2 = Lesson::factory()->create(['section_id' => $section1->id, 'order' => 0]);
        $s2Lesson1 = Lesson::factory()->create(['section_id' => $section2->id, 'order' => 0]);

        $this->assertNull($s1Lesson1->previousLesson());
        $this->assertSame($s1Lesson1->id, $s1Lesson2->previousLesson()?->id);
        $this->assertSame($s1Lesson2->id, $s2Lesson1->previousLesson()?->id);
    }

    public function test_previous_lesson_preserves_cross_section_and_gapped_ordering(): void
    {
        $otherCourse = Course::factory()->create(['status' => 'published']);
        $otherSection = Section::factory()->create(['course_id' => $otherCourse->id, 'order' => 1]);
        Lesson::factory()->create(['section_id' => $otherSection->id, 'order' => 99]);

        $course = Course::factory()->create(['status' => 'published']);
        $section1 = Section::factory()->create(['course_id' => $course->id, 'order' => 10]);
        $emptySection = Section::factory()->create(['course_id' => $course->id, 'order' => 20]);
        $section3 = Section::factory()->create(['course_id' => $course->id, 'order' => 30]);

        $s1Lesson1 = Lesson::factory()->create(['section_id' => $section1->id, 'order' => 5]);
        $s1Lesson2 = Lesson::factory()->create(['section_id' => $section1->id, 'order' => 15]);
        $s3Lesson1 = Lesson::factory()->create(['section_id' => $section3->id, 'order' => 1]);
        $s3Lesson2 = Lesson::factory()->create(['section_id' => $section3->id, 'order' => 2]);

        $this->assertNull($s1Lesson1->previousLesson());
        $this->assertSame($s1Lesson1->id, $s1Lesson2->previousLesson()?->id);
        $this->assertSame($s1Lesson2->id, $s3Lesson1->previousLesson()?->id);
        $this->assertSame($s3Lesson1->id, $s3Lesson2->previousLesson()?->id);
        $this->assertSame($course->id, $emptySection->course_id);
    }

    public function test_cross_section_gating_blocks_first_lesson_of_next_section_until_last_of_previous_completed(): void
    {
        $student = User::factory()->student()->create();
        $course = Course::factory()->create(['status' => 'published', 'is_public' => false, 'price' => 50]);
        $section1 = Section::factory()->create(['course_id' => $course->id, 'order' => 1]);
        $section2 = Section::factory()->create(['course_id' => $course->id, 'order' => 2]);

        $s1Lesson1 = Lesson::factory()->create(['section_id' => $section1->id, 'order' => 1, 'is_published' => true]);
        $s1Lesson2 = Lesson::factory()->create(['section_id' => $section1->id, 'order' => 2, 'is_published' => true]);
        $s2Lesson1 = Lesson::factory()->create(['section_id' => $section2->id, 'order' => 1, 'is_published' => true]);

        Enrollment::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'status' => 'approved',
        ]);

        UserLessonProgress::create([
            'user_id' => $student->id,
            'lesson_id' => $s1Lesson1->id,
            'watched_percent' => 100,
            'completed' => true,
        ]);

        Sanctum::actingAs($student);

        // s1Lesson2 is completed=false, so s2Lesson1 must remain forbidden
        $this->getJson("/api/lessons/{$s2Lesson1->id}")->assertForbidden();

        // Completing s1Lesson2 unlocks s2Lesson1
        UserLessonProgress::create([
            'user_id' => $student->id,
            'lesson_id' => $s1Lesson2->id,
            'watched_percent' => 100,
            'completed' => true,
        ]);

        $this->getJson("/api/lessons/{$s2Lesson1->id}")->assertOk();
    }
}
