<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Instructor;
use App\Models\Section;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private function createNotificationFor(User $user, array $data = [], bool $read = false): DatabaseNotification
    {
        return DatabaseNotification::create([
            'id' => Str::uuid()->toString(),
            'type' => 'App\\Notifications\\SystemNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'data' => array_merge([
                'title' => 'إشعار تجريبي',
                'body' => 'محتوى الإشعار',
                'type' => 'enrollment',
                'action_url' => '/dashboard/courses',
            ], $data),
            'read_at' => $read ? now() : null,
        ]);
    }

    public function test_unauthenticated_user_cannot_access_notifications(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->postJson('/api/notifications/read-all')->assertUnauthorized();
        $this->postJson('/api/notifications/fake-id/read')->assertUnauthorized();
    }

    public function test_user_can_list_own_notifications_with_unread_count_and_bounded_per_page(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        for ($i = 0; $i < 25; $i++) {
            $this->createNotificationFor($user, ['title' => "Notification {$i}"], $i < 5);
        }
        $this->createNotificationFor($other, ['title' => 'Other user notification']);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/notifications?per_page=100');

        $response->assertOk()
            ->assertJsonPath('meta.unread_count', 20)
            ->assertJsonCount(20, 'data');
    }

    public function test_user_cannot_mark_another_users_notification_as_read(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $otherNotification = $this->createNotificationFor($other);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/notifications/{$otherNotification->id}/read")
            ->assertNotFound();

        $this->assertNull($otherNotification->fresh()->read_at);
    }

    public function test_user_can_mark_single_notification_as_read(): void
    {
        $user = User::factory()->create();
        $notification = $this->createNotificationFor($user);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/notifications/{$notification->id}/read")
            ->assertOk();

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_user_can_mark_all_own_notifications_as_read_without_affecting_others(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $n1 = $this->createNotificationFor($user);
        $n2 = $this->createNotificationFor($user);
        $otherN = $this->createNotificationFor($other);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/notifications/read-all')
            ->assertOk();

        $this->assertNotNull($n1->fresh()->read_at);
        $this->assertNotNull($n2->fresh()->read_at);
        $this->assertNull($otherN->fresh()->read_at);
    }

    public function test_student_paid_enrollment_request_notifies_all_admins(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();
        $course = Course::create([
            'title' => 'Paid Course',
            'description' => 'Paid course description',
            'is_public' => false,
            'price' => 150,
            'status' => 'published',
        ]);

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/courses/{$course->id}/enroll")
            ->assertCreated();

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'notifiable_type' => User::class,
        ]);

        $notification = $admin->notifications()->first();
        $this->assertSame('enrollment', $notification->data['type']);
        $this->assertSame('/admin?tab=enrollments', $notification->data['action_url']);
    }

    public function test_student_free_enrollment_notifies_linked_instructor(): void
    {
        $instructorRole = Role::findOrCreate('instructor', 'web');
        $instructorUser = User::factory()->create();
        $instructorUser->assignRole($instructorRole);

        $instructor = Instructor::firstOrCreate(
            ['user_id' => $instructorUser->id],
            ['name' => $instructorUser->name]
        );

        $student = User::factory()->student()->create();
        $course = Course::create([
            'title' => 'Free Course',
            'description' => 'Free course description',
            'is_public' => true,
            'price' => 0,
            'status' => 'published',
            'instructor_id' => $instructor->id,
        ]);

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/courses/{$course->id}/enroll")
            ->assertCreated();

        $notification = $instructorUser->notifications()->first();
        $this->assertNotNull($notification);
        $this->assertSame('enrollment', $notification->data['type']);
        $this->assertSame("/instructor/courses/{$course->id}", $notification->data['action_url']);
    }

    public function test_admin_enrollment_decision_notifies_student_and_approval_notifies_instructor(): void
    {
        $admin = User::factory()->admin()->create();
        $instructorRole = Role::findOrCreate('instructor', 'web');
        $instructorUser = User::factory()->create();
        $instructorUser->assignRole($instructorRole);

        $instructor = Instructor::firstOrCreate(
            ['user_id' => $instructorUser->id],
            ['name' => $instructorUser->name]
        );

        $course = Course::create([
            'title' => 'Bootcamp Course',
            'description' => 'Paid bootcamp',
            'is_public' => false,
            'price' => 200,
            'status' => 'published',
            'instructor_id' => $instructor->id,
        ]);

        $studentApproved = User::factory()->student()->create();
        $studentRejected = User::factory()->student()->create();

        $enrollmentToApprove = Enrollment::create([
            'user_id' => $studentApproved->id,
            'course_id' => $course->id,
            'status' => 'pending',
        ]);
        $enrollmentToReject = Enrollment::create([
            'user_id' => $studentRejected->id,
            'course_id' => $course->id,
            'status' => 'pending',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/enrollments/{$enrollmentToApprove->id}", ['status' => 'approved'])
            ->assertOk();

        $this->assertCount(1, $studentApproved->notifications);
        $this->assertSame('enrollment', $studentApproved->notifications->first()->data['type']);
        $this->assertSame("/courses/{$course->id}", $studentApproved->notifications->first()->data['action_url']);

        $this->assertCount(1, $instructorUser->notifications);
        $this->assertSame('enrollment', $instructorUser->notifications->first()->data['type']);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/admin/enrollments/{$enrollmentToReject->id}", ['status' => 'rejected'])
            ->assertOk();

        $this->assertCount(1, $studentRejected->notifications);
        $this->assertSame('enrollment', $studentRejected->notifications->first()->data['type']);
        $this->assertSame('/dashboard/courses', $studentRejected->notifications->first()->data['action_url']);
        $this->assertCount(1, $instructorUser->fresh()->notifications);
    }

    public function test_creating_lesson_notifies_only_approved_enrolled_students(): void
    {
        $admin = User::factory()->admin()->create();
        $instructorRole = Role::findOrCreate('instructor', 'web');
        $instructorUser = User::factory()->create();
        $instructorUser->assignRole($instructorRole);

        $instructor = Instructor::firstOrCreate(
            ['user_id' => $instructorUser->id],
            ['name' => $instructorUser->name]
        );

        $course = Course::create([
            'title' => 'Lesson Notification Course',
            'description' => 'Desc',
            'is_public' => false,
            'price' => 100,
            'status' => 'published',
            'instructor_id' => $instructor->id,
        ]);
        $section = Section::create([
            'course_id' => $course->id,
            'title' => 'Section 1',
            'order' => 1,
        ]);

        $approvedStudent = User::factory()->student()->create();
        $pendingStudent = User::factory()->student()->create();
        $outsiderStudent = User::factory()->student()->create();

        Enrollment::create(['user_id' => $approvedStudent->id, 'course_id' => $course->id, 'status' => 'approved']);
        Enrollment::create(['user_id' => $pendingStudent->id, 'course_id' => $course->id, 'status' => 'pending']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/sections/{$section->id}/lessons", ['title' => 'Admin Lesson'])
            ->assertCreated();

        $this->actingAs($instructorUser, 'sanctum')
            ->postJson("/api/instructor/sections/{$section->id}/lessons", ['title' => 'Instructor Lesson'])
            ->assertCreated();

        $this->assertCount(2, $approvedStudent->fresh()->notifications);
        $this->assertSame('lesson', $approvedStudent->fresh()->notifications->first()->data['type']);
        $this->assertCount(0, $pendingStudent->fresh()->notifications);
        $this->assertCount(0, $outsiderStudent->fresh()->notifications);
    }

    public function test_scheduling_zoom_meeting_notifies_only_approved_enrolled_students(): void
    {
        $admin = User::factory()->admin()->create();
        $course = Course::create([
            'title' => 'Zoom Course',
            'description' => 'Desc',
            'is_public' => false,
            'price' => 100,
            'status' => 'published',
        ]);

        $approvedStudent = User::factory()->student()->create();
        $pendingStudent = User::factory()->student()->create();

        Enrollment::create(['user_id' => $approvedStudent->id, 'course_id' => $course->id, 'status' => 'approved']);
        Enrollment::create(['user_id' => $pendingStudent->id, 'course_id' => $course->id, 'status' => 'pending']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/zoom-meetings', [
                'course_id' => $course->id,
                'title' => 'Weekly Live Q&A',
                'zoom_link' => 'https://zoom.us/j/123456789',
                'starts_at' => now()->addDay()->toIso8601String(),
                'duration_minutes' => 60,
            ])
            ->assertCreated();

        $this->assertCount(1, $approvedStudent->fresh()->notifications);
        $this->assertSame('zoom_meeting', $approvedStudent->fresh()->notifications->first()->data['type']);
        $this->assertSame("/courses/{$course->id}", $approvedStudent->fresh()->notifications->first()->data['action_url']);
        $this->assertCount(0, $pendingStudent->fresh()->notifications);
    }

    public function test_student_course_review_notifies_linked_instructor(): void
    {
        $instructorRole = Role::findOrCreate('instructor', 'web');
        $instructorUser = User::factory()->create();
        $instructorUser->assignRole($instructorRole);

        $instructor = Instructor::firstOrCreate(
            ['user_id' => $instructorUser->id],
            ['name' => $instructorUser->name]
        );

        $course = Course::create([
            'title' => 'Reviewed Course',
            'description' => 'Desc',
            'is_public' => true,
            'price' => 0,
            'status' => 'published',
            'instructor_id' => $instructor->id,
        ]);

        $student = User::factory()->student()->create();

        $this->actingAs($student, 'sanctum')
            ->postJson("/api/courses/{$course->id}/reviews", [
                'rating' => 5,
                'comment' => 'Great course!',
            ])
            ->assertCreated();

        $this->assertCount(1, $instructorUser->fresh()->notifications);
        $notification = $instructorUser->fresh()->notifications->first();
        $this->assertSame('review', $notification->data['type']);
        $this->assertSame("/instructor/courses/{$course->id}", $notification->data['action_url']);
    }
}
