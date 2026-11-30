<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_user_cannot_submit_review(): void
    {
        $course = Course::factory()->create(['is_public' => true]);

        $this->postJson("/api/courses/{$course->id}/reviews", [
            'rating' => 5,
            'comment' => 'ممتاز',
        ])->assertUnauthorized();
    }

    public function test_authenticated_user_can_review_free_course_without_enrollment(): void
    {
        $user = User::factory()->create();
        $course = Course::factory()->create(['is_public' => true]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/courses/{$course->id}/reviews", [
                'rating' => 5,
                'comment' => 'كورس رائع ومفيد جداً',
            ])
            ->assertCreated()
            ->assertJsonPath('data.rating', 5);
    }

    public function test_non_enrolled_user_cannot_review_paid_course(): void
    {
        $user = User::factory()->create();
        $course = Course::factory()->create(['is_public' => false, 'price' => 199]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/courses/{$course->id}/reviews", [
                'rating' => 4,
                'comment' => 'محاولة تقييم بدون اشتراك',
            ])
            ->assertForbidden();
    }

    public function test_enrolled_user_can_review_paid_course_and_update_existing_review(): void
    {
        $user = User::factory()->create();
        $course = Course::factory()->create(['is_public' => false, 'price' => 199]);

        Enrollment::create([
            'user_id' => $user->id,
            'course_id' => $course->id,
            'status' => 'approved',
            'enrolled_at' => now(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/courses/{$course->id}/reviews", [
                'rating' => 4,
                'comment' => 'جيد جداً',
            ])
            ->assertCreated();

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/courses/{$course->id}/reviews", [
                'rating' => 5,
                'comment' => 'تحديث: ممتاز بعد إكمال الكورس',
            ])
            ->assertOk()
            ->assertJsonPath('data.rating', 5);

        $this->assertDatabaseCount('course_reviews', 1);
    }

    public function test_rating_must_be_between_1_and_5(): void
    {
        $user = User::factory()->create();
        $course = Course::factory()->create(['is_public' => true]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/courses/{$course->id}/reviews", ['rating' => 0])
            ->assertUnprocessable();

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/courses/{$course->id}/reviews", ['rating' => 6])
            ->assertUnprocessable();
    }

    public function test_public_can_list_course_reviews_with_average_and_count(): void
    {
        $u1 = User::factory()->create();
        $u2 = User::factory()->create();
        $course = Course::factory()->create(['is_public' => true]);

        $this->actingAs($u1, 'sanctum')->postJson("/api/courses/{$course->id}/reviews", ['rating' => 5]);
        $this->actingAs($u2, 'sanctum')->postJson("/api/courses/{$course->id}/reviews", ['rating' => 3]);

        $this->getJson("/api/courses/{$course->id}/reviews")
            ->assertOk()
            ->assertJsonPath('meta.average_rating', 4)
            ->assertJsonPath('meta.total_reviews', 2)
            ->assertJsonCount(2, 'data');
    }
}
