<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateEnrollmentRequest;
use App\Http\Resources\EnrollmentResource;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\EnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class EnrollmentController extends Controller
{
    public function __construct(
        private readonly EnrollmentService $enrollmentService,
    ) {}

    /** Lists all enrollments with user and course (eager-loaded). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(max($request->integer('per_page', 50), 1), 100);

        return EnrollmentResource::collection(
            Enrollment::with(['user', 'course'])->latest()->paginate($perPage)
        );
    }

    /** Manually registers a student into a course. */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['required', 'exists:courses,id'],
            'student_email' => ['required', 'email'],
            'student_name' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:pending,approved,rejected'],
            'payment_confirmed' => ['nullable', 'boolean'],
        ]);

        $user = User::where('email', $validated['student_email'])->first();
        if (! $user) {
            $user = User::create([
                'name' => $validated['student_name'] ?: explode('@', $validated['student_email'])[0],
                'email' => $validated['student_email'],
                'password' => Hash::make(Str::random(16)),
                'is_active' => true,
            ]);
            $studentRole = Role::findOrCreate('student', 'web');
            $user->assignRole($studentRole);
        }

        $existing = Enrollment::where('user_id', $user->id)
            ->where('course_id', $validated['course_id'])
            ->first();

        if ($existing) {
            $existing->status = $validated['status'] ?? 'approved';
            $existing->save();
            $enrollment = $existing;
        } else {
            $enrollment = Enrollment::create([
                'user_id' => $user->id,
                'course_id' => $validated['course_id'],
                'status' => $validated['status'] ?? 'approved',
            ]);
        }

        return (new EnrollmentResource($enrollment->loadMissing(['user', 'course'])))
            ->response()
            ->setStatusCode(201);
    }

    /** Delegates the status transition (rules + lock) to the service. */
    public function update(UpdateEnrollmentRequest $request, Enrollment $enrollment): JsonResponse
    {
        $status = $request->validated('status');
        $updated = $this->enrollmentService->changeStatus($enrollment, $status);

        if ($updated->user) {
            $isApproved = $status === 'approved';
            $updated->user->notify(new SystemNotification(
                title: $isApproved ? 'تم قبول اشتراكك' : 'تم رفض طلب الاشتراك',
                body: $isApproved
                    ? "تم قبول اشتراكك في كورس {$updated->course->title}"
                    : "نعتذر، تم رفض طلب اشتراكك في كورس {$updated->course->title}",
                type: 'enrollment',
                actionUrl: $isApproved ? "/courses/{$updated->course_id}" : '/dashboard/courses',
            ));
        }

        if ($status === 'approved') {
            $instructorUser = $updated->course?->instructor?->user;
            if ($instructorUser) {
                $instructorUser->notify(new SystemNotification(
                    title: 'اشتراك طالب جديد',
                    body: "انضم {$updated->user?->name} إلى كورس {$updated->course->title}",
                    type: 'enrollment',
                    actionUrl: "/instructor/courses/{$updated->course_id}",
                ));
            }
        }

        return response()->json([
            'message' => 'تم تحديث حالة التسجيل',
            'enrollment' => new EnrollmentResource($updated),
        ]);
    }
}
