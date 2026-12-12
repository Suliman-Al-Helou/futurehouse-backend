<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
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

    public function test_public_list_returns_rating_breakdown_initialized_and_aggregated_across_all_pages(): void
    {
        $emptyCourse = Course::factory()->create(['is_public' => true]);

        $this->getJson("/api/courses/{$emptyCourse->id}/reviews")
            ->assertOk()
            ->assertJsonPath('meta.my_review', null)
            ->assertJsonPath('meta.rating_breakdown', [
                '5' => 0,
                '4' => 0,
                '3' => 0,
                '2' => 0,
                '1' => 0,
            ]);

        $course = Course::factory()->create(['is_public' => true]);
        foreach ([5, 5, 4, 3, 2, 1, 5] as $rating) {
            $student = User::factory()->create();
            CourseReview::create([
                'course_id' => $course->id,
                'user_id' => $student->id,
                'rating' => $rating,
                'comment' => "تقييم {$rating}",
            ]);
        }

        $this->getJson("/api/courses/{$course->id}/reviews?per_page=3&page=2")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.total_reviews', 7)
            ->assertJsonPath('meta.rating_breakdown', [
                '5' => 3,
                '4' => 1,
                '3' => 1,
                '2' => 1,
                '1' => 1,
            ]);
    }

    public function test_per_page_is_clamped_between_1_and_20(): void
    {
        $course = Course::factory()->create(['is_public' => true]);
        for ($i = 0; $i < 21; $i++) {
            $student = User::factory()->create();
            CourseReview::create([
                'course_id' => $course->id,
                'user_id' => $student->id,
                'rating' => 5,
            ]);
        }

        $this->getJson("/api/courses/{$course->id}/reviews?per_page=0")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.last_page', 21);

        $this->getJson("/api/courses/{$course->id}/reviews?per_page=50")
            ->assertOk()
            ->assertJsonCount(20, 'data')
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_authenticated_user_receives_my_review_and_is_mine_flag_on_get(): void
    {
        $course = Course::factory()->create(['is_public' => true]);
        $reviewerA = User::factory()->create(['name' => 'أحمد']);
        $reviewerB = User::factory()->create(['name' => 'سارة']);
        $nonReviewer = User::factory()->create(['name' => 'خالد']);

        $reviewA = CourseReview::create([
            'course_id' => $course->id,
            'user_id' => $reviewerA->id,
            'rating' => 4,
            'comment' => 'مفيد جداً',
        ]);
        $reviewB = CourseReview::create([
            'course_id' => $course->id,
            'user_id' => $reviewerB->id,
            'rating' => 5,
            'comment' => 'رائع',
        ]);

        // Guest request
        $this->getJson("/api/courses/{$course->id}/reviews")
            ->assertOk()
            ->assertJsonPath('meta.my_review', null)
            ->assertJsonPath('data.0.is_mine', false)
            ->assertJsonPath('data.1.is_mine', false);

        // Authenticated non-reviewer
        $this->actingAs($nonReviewer, 'sanctum')
            ->getJson("/api/courses/{$course->id}/reviews")
            ->assertOk()
            ->assertJsonPath('meta.my_review', null)
            ->assertJsonPath('data.0.is_mine', false)
            ->assertJsonPath('data.1.is_mine', false);

        // Authenticated reviewer A
        $response = $this->actingAs($reviewerA, 'sanctum')
            ->getJson("/api/courses/{$course->id}/reviews")
            ->assertOk()
            ->assertJsonPath('meta.my_review.id', $reviewA->id)
            ->assertJsonPath('meta.my_review.rating', 4)
            ->assertJsonPath('meta.my_review.comment', 'مفيد جداً');

        $items = collect($response->json('data'))->keyBy('id');
        $this->assertTrue($items[$reviewA->id]['is_mine']);
        $this->assertFalse($items[$reviewB->id]['is_mine']);
    }

    public function test_course_instructor_cannot_review_own_course(): void
    {
        $instructorUser = User::factory()->create();
        $instructorUser->syncRoles(Role::findOrCreate('instructor', 'web'));
        $instructor = Instructor::firstOrCreate(
            ['user_id' => $instructorUser->id],
            ['name' => 'المدرب'],
        );
        $otherUser = User::factory()->create();

        $freeCourse = Course::factory()->create([
            'is_public' => true,
            'instructor_id' => $instructor->id,
        ]);

        $this->actingAs($instructorUser, 'sanctum')
            ->postJson("/api/courses/{$freeCourse->id}/reviews", [
                'rating' => 5,
                'comment' => 'تقييم ذاتي',
            ])
            ->assertForbidden();

        // Another user can still review the free course
        $this->actingAs($otherUser, 'sanctum')
            ->postJson("/api/courses/{$freeCourse->id}/reviews", ['rating' => 5])
            ->assertCreated();
    }

    public function test_pending_and_rejected_enrollment_cannot_review_paid_course(): void
    {
        $pendingUser = User::factory()->create();
        $rejectedUser = User::factory()->create();
        $course = Course::factory()->create(['is_public' => false, 'price' => 199]);

        Enrollment::create([
            'user_id' => $pendingUser->id,
            'course_id' => $course->id,
            'status' => 'pending',
            'enrolled_at' => now(),
        ]);
        Enrollment::create([
            'user_id' => $rejectedUser->id,
            'course_id' => $course->id,
            'status' => 'rejected',
            'enrolled_at' => now(),
        ]);

        $this->actingAs($pendingUser, 'sanctum')
            ->postJson("/api/courses/{$course->id}/reviews", ['rating' => 5])
            ->assertForbidden();

        $this->actingAs($rejectedUser, 'sanctum')
            ->postJson("/api/courses/{$course->id}/reviews", ['rating' => 5])
            ->assertForbidden();
    }

    public function test_whitespace_only_comment_normalizes_to_null_and_surrounding_whitespace_is_trimmed(): void
    {
        $user = User::factory()->create();
        $course = Course::factory()->create(['is_public' => true]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/courses/{$course->id}/reviews", [
                'rating' => 4,
                'comment' => "   \n\t  ",
            ])
            ->assertCreated()
            ->assertJsonPath('data.comment', null);

        $this->assertDatabaseHas('course_reviews', [
            'course_id' => $course->id,
            'user_id' => $user->id,
            'comment' => null,
        ]);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/courses/{$course->id}/reviews", [
                'rating' => 5,
                'comment' => '  كورس ممتاز  ',
            ])
            ->assertOk()
            ->assertJsonPath('data.comment', 'كورس ممتاز');
    }

    public function test_store_review_endpoint_is_rate_limited(): void
    {
        $user = User::factory()->create();
        $course = Course::factory()->create(['is_public' => true]);

        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($user, 'sanctum')
                ->postJson("/api/courses/{$course->id}/reviews", ['rating' => 5])
                ->assertSuccessful();
        }

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/courses/{$course->id}/reviews", ['rating' => 5])
            ->assertStatus(429);
    }
}
