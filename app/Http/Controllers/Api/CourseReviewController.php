<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Notifications\SystemNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseReviewController extends Controller
{
    public function index(Request $request, Course $course): JsonResponse
    {
        abort_if($course->status === 'draft', 404);

        $perPage = min(max($request->integer('per_page', 10), 1), 20);

        $query = CourseReview::where('course_id', $course->id)
            ->with('user:id,name')
            ->latest();

        $paginator = $query->paginate($perPage);
        $total = CourseReview::where('course_id', $course->id)->count();
        $avg = $total > 0 ? CourseReview::where('course_id', $course->id)->avg('rating') : null;

        $data = $paginator->getCollection()->map(fn (CourseReview $review) => [
            'id' => $review->id,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'created_at' => $review->created_at?->toISOString(),
            'user' => [
                'name' => $review->user->name ?? 'طالب',
            ],
        ]);

        return response()->json([
            'data' => $data,
            'meta' => [
                'average_rating' => $avg ? round((float) $avg, 1) : 0,
                'total_reviews' => $total,
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    public function store(Request $request, Course $course): JsonResponse
    {
        abort_if($course->status === 'draft', 404);

        $user = $request->user();

        if (! $course->isFree()) {
            $isEnrolled = Enrollment::where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->where('status', 'approved')
                ->exists();

            if (! $isEnrolled) {
                return response()->json(['message' => 'يجب الاشتراك في الكورس لتقييمه.'], 403);
            }
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $review = CourseReview::updateOrCreate(
            ['course_id' => $course->id, 'user_id' => $user->id],
            [
                'rating' => $validated['rating'],
                'comment' => $validated['comment'] ?? null,
            ]
        );

        if ($review->wasRecentlyCreated) {
            $instructorUser = $course->instructor?->user;
            if ($instructorUser) {
                $instructorUser->notify(new SystemNotification(
                    title: 'تقييم جديد على الكورس',
                    body: "قيّم {$user->name} كورس {$course->title} بـ {$review->rating} نجوم",
                    type: 'review',
                    actionUrl: "/instructor/courses/{$course->id}",
                ));
            }
        }

        return response()->json([
            'data' => [
                'id' => $review->id,
                'rating' => $review->rating,
                'comment' => $review->comment,
                'created_at' => $review->created_at?->toISOString(),
            ],
        ], $review->wasRecentlyCreated ? 201 : 200);
    }
}
