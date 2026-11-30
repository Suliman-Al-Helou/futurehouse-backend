<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LessonAccessAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Course $paidCourse;

    private Lesson $paidLesson;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->student()->create();

        $this->paidCourse = Course::create([
            'title' => 'Paid Course',
            'description' => 'Testing lesson authorization',
            'status' => 'published',
            'is_public' => false,
            'is_free' => false,
            'price' => 100,
        ]);

        $section = Section::create([
            'course_id' => $this->paidCourse->id,
            'title' => 'Section 1',
            'order' => 1,
        ]);

        $this->paidLesson = Lesson::create([
            'section_id' => $section->id,
            'title' => 'Protected Lesson 1',
            'video_id' => 'dQw4w9WgXcQ',
            'video_provider' => 'youtube',
            'order' => 1,
            'is_published' => true,
            'is_preview' => false,
            'duration' => 120,
        ]);
    }

    public function test_non_enrolled_student_on_paid_course_receives_403_without_video_payload(): void
    {
        Sanctum::actingAs($this->student);

        $response = $this->getJson("/api/lessons/{$this->paidLesson->id}");

        $response->assertForbidden();
        $response->assertJsonMissingPath('video_id');
        $response->assertJsonMissingPath('playback');
    }

    public function test_pending_and_rejected_enrollments_on_paid_course_receive_403_without_video_payload(): void
    {
        $enrollment = Enrollment::create([
            'user_id' => $this->student->id,
            'course_id' => $this->paidCourse->id,
            'status' => 'pending',
            'enrolled_at' => now(),
        ]);

        Sanctum::actingAs($this->student);

        $pendingResponse = $this->getJson("/api/lessons/{$this->paidLesson->id}");
        $pendingResponse->assertForbidden();
        $pendingResponse->assertJsonMissingPath('video_id');
        $pendingResponse->assertJsonMissingPath('playback');

        $enrollment->update(['status' => 'rejected']);

        $rejectedResponse = $this->getJson("/api/lessons/{$this->paidLesson->id}");
        $rejectedResponse->assertForbidden();
        $rejectedResponse->assertJsonMissingPath('video_id');
        $rejectedResponse->assertJsonMissingPath('playback');
    }

    public function test_draft_course_lesson_returns_404_without_video_payload(): void
    {
        $draftCourse = Course::create([
            'title' => 'Draft Course',
            'description' => 'Unpublished course',
            'status' => 'draft',
            'is_public' => false,
            'is_free' => false,
            'price' => 100,
        ]);

        $section = Section::create([
            'course_id' => $draftCourse->id,
            'title' => 'Draft Section',
            'order' => 1,
        ]);

        $draftLesson = Lesson::create([
            'section_id' => $section->id,
            'title' => 'Draft Course Lesson',
            'video_id' => 'draftVid123',
            'video_provider' => 'youtube',
            'order' => 1,
            'is_published' => true,
            'is_preview' => false,
            'duration' => 60,
        ]);

        Enrollment::create([
            'user_id' => $this->student->id,
            'course_id' => $draftCourse->id,
            'status' => 'approved',
            'enrolled_at' => now(),
        ]);

        Sanctum::actingAs($this->student);

        $response = $this->getJson("/api/lessons/{$draftLesson->id}");

        $response->assertNotFound();
        $response->assertJsonMissingPath('video_id');
        $response->assertJsonMissingPath('playback');
    }

    public function test_cross_course_idor_lesson_access_returns_403_without_video_payload(): void
    {
        $otherCourse = Course::create([
            'title' => 'Enrolled Course',
            'description' => 'Course the student is enrolled in',
            'status' => 'published',
            'is_public' => false,
            'is_free' => false,
            'price' => 100,
        ]);

        Enrollment::create([
            'user_id' => $this->student->id,
            'course_id' => $otherCourse->id,
            'status' => 'approved',
            'enrolled_at' => now(),
        ]);

        Sanctum::actingAs($this->student);

        // Student is approved in $otherCourse, but guesses $this->paidLesson->id from $this->paidCourse
        $response = $this->getJson("/api/lessons/{$this->paidLesson->id}");

        $response->assertForbidden();
        $response->assertJsonMissingPath('video_id');
        $response->assertJsonMissingPath('playback');
    }
}
