<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseReview;
use App\Models\Enrollment;
use App\Models\Instructor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class CourseReviewController extends Controller
{
    public function index(Request $request, Course $course): JsonResponse
    {
        abort_if($course->status === 'draft', 404);

        $perPage = min(max($request->integer('per_page', 10), 1), 20);

        $paginator = CourseReview::where('course_id', $course->id)
            ->with('user:id,name')
            ->latest()
            ->paginate($perPage);

        $countsByRating = CourseReview::where('course_id', $course->id)
            ->selectRaw('rating, COUNT(*) as aggregate')
            ->groupBy('rating')
            ->pluck('aggregate', 'rating');

        $ratingBreakdown = $this->formatRatingBreakdown($countsByRating);

        $total = (int) array_sum($ratingBreakdown);
        $ratingSum = ($ratingBreakdown[5] * 5)
            + ($ratingBreakdown[4] * 4)
            + ($ratingBreakdown[3] * 3)
            + ($ratingBreakdown[2] * 2)
            + $ratingBreakdown[1];
        $averageRating = $total > 0 ? round($ratingSum / $total, 1) : 0;

        $authUserId = auth('sanctum')->id();
        $myReview = $authUserId !== null
            ? CourseReview::where('course_id', $course->id)
                ->where('user_id', $authUserId)
                ->first()
            : null;

        $data = $paginator->getCollection()->map(fn (CourseReview $review) => [
            'id' => $review->id,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'created_at' => $review->created_at?->toISOString(),
            'is_mine' => $authUserId !== null && $review->user_id === $authUserId,
            'user' => [
                'name' => $review->user->name ?? 'طالب',
            ],
        ]);

        return response()->json([
            'data' => $data,
            'meta' => [
                'average_rating' => $averageRating,
                'total_reviews' => $total,
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                /** @var array<string, int> */
                'rating_breakdown' => $ratingBreakdown,
                'my_review' => $myReview ? [
                    'id' => $myReview->id,
                    'rating' => $myReview->rating,
                    'comment' => $myReview->comment,
                    'created_at' => $myReview->created_at?->toISOString(),
                ] : null,
            ],
        ]);
    }

    public function store(Request $request, Course $course): JsonResponse
    {
        abort_if($course->status === 'draft', 404);

        $user = $request->user();

        $isCourseInstructor = $course->instructor_id !== null
            && Instructor::where('id', $course->instructor_id)
                ->where('user_id', $user->id)
                ->exists();

        if ($isCourseInstructor) {
            return response()->json(['message' => 'لا يمكنك تقييم كورس تقوم بتدريسه.'], 403);
        }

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

        $trimmedComment = isset($validated['comment']) ? trim($validated['comment']) : '';
        $normalizedComment = $trimmedComment !== '' ? $trimmedComment : null;

        $review = CourseReview::updateOrCreate(
            ['course_id' => $course->id, 'user_id' => $user->id],
            [
                'rating' => $validated['rating'],
                'comment' => $normalizedComment,
            ]
        );

        return response()->json([
            'data' => [
                'id' => $review->id,
                'rating' => $review->rating,
                'comment' => $review->comment,
                'created_at' => $review->created_at?->toISOString(),
            ],
        ], $review->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * @param  Collection<int, int|string>  $countsByRating
     * @return array{5: int, 4: int, 3: int, 2: int, 1: int}
     */
    private function formatRatingBreakdown(Collection $countsByRating): array
    {
        return [
            5 => (int) ($countsByRating[5] ?? 0),
            4 => (int) ($countsByRating[4] ?? 0),
            3 => (int) ($countsByRating[3] ?? 0),
            2 => (int) ($countsByRating[2] ?? 0),
            1 => (int) ($countsByRating[1] ?? 0),
        ];
    }
}
