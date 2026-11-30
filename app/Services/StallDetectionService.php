<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\UserLessonProgress;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class StallDetectionService
{
    public const STATUS_COMPLETED = 'completed';

    public const STATUS_NOT_STARTED = 'not_started';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_AT_RISK = 'at_risk';

    public const STATUS_STALLED = 'stalled';

    public function analyzeCourse(Course $course, int $perPage = 20, int $page = 1): array
    {
        $perPage = min(max($perPage, 1), 50);
        $page = max($page, 1);

        $lessons = $course->sections()
            ->orderBy('order')
            ->with(['lessons' => fn ($q) => $q->where('is_published', true)->orderBy('order')])
            ->get()
            ->flatMap->lessons
            ->values();

        $totalLessons = $lessons->count();
        $lessonIds = $lessons->pluck('id');

        $enrollments = Enrollment::query()
            ->where('course_id', $course->id)
            ->where('status', 'approved')
            ->with('user:id,name')
            ->get();

        $progressByUser = UserLessonProgress::query()
            ->whereIn('lesson_id', $lessonIds)
            ->whereIn('user_id', $enrollments->pluck('user_id'))
            ->get()
            ->groupBy('user_id');

        $summary = [
            self::STATUS_COMPLETED => 0,
            self::STATUS_NOT_STARTED => 0,
            self::STATUS_ACTIVE => 0,
            self::STATUS_AT_RISK => 0,
            self::STATUS_STALLED => 0,
        ];

        $atRiskOrStalledStudents = collect();
        $lessonDropOffs = $lessons->mapWithKeys(fn ($lesson) => [
            $lesson->id => [
                'lesson_id' => $lesson->id,
                'title' => $lesson->title,
                'has_video' => $lesson->video_id !== null,
                'drop_off_count' => 0,
                'positions' => [],
            ],
        ])->toArray();

        $now = Carbon::now();

        foreach ($enrollments as $enrollment) {
            $userProgress = $progressByUser->get($enrollment->user_id, collect());
            $completedIds = $userProgress->where('completed', true)->pluck('lesson_id')->flip();

            $status = $this->classifyEnrollment($enrollment, $userProgress, $completedIds->count(), $totalLessons, $now);
            $summary[$status]++;

            if (! in_array($status, [self::STATUS_AT_RISK, self::STATUS_STALLED], true)) {
                continue;
            }

            $dropOffLesson = $lessons->first(fn ($lesson) => ! $completedIds->has($lesson->id));
            $lastActivity = $this->resolveLastActivity($enrollment, $userProgress);
            $daysInactive = max(0, (int) $lastActivity->diffInDays($now));

            if ($dropOffLesson) {
                $lessonDropOffs[$dropOffLesson->id]['drop_off_count']++;
                $lessonProgress = $userProgress->firstWhere('lesson_id', $dropOffLesson->id);
                if ($dropOffLesson->video_id !== null && $lessonProgress && $lessonProgress->last_position > 0) {
                    $lessonDropOffs[$dropOffLesson->id]['positions'][] = (int) $lessonProgress->last_position;
                }
            }

            $atRiskOrStalledStudents->push([
                'student_id' => $enrollment->user_id,
                'student_name' => $enrollment->user?->name,
                'engagement_status' => $status,
                'days_inactive' => $daysInactive,
                'drop_off_lesson_id' => $dropOffLesson?->id,
                'drop_off_lesson_title' => $dropOffLesson?->title,
            ]);
        }

        $sortedStudents = $atRiskOrStalledStudents
            ->sortByDesc('days_inactive')
            ->values();

        $totalStudents = $sortedStudents->count();
        $pagedStudents = $sortedStudents->forPage($page, $perPage)->values();

        $lessonStats = collect($lessonDropOffs)->map(function (array $item) {
            $positions = $item['positions'];
            $avgSeconds = count($positions) > 0 ? (int) round(array_sum($positions) / count($positions)) : null;

            return [
                'lesson_id' => $item['lesson_id'],
                'title' => $item['title'],
                'has_video' => $item['has_video'],
                'drop_off_count' => $item['drop_off_count'],
                'avg_drop_off_seconds' => $avgSeconds,
            ];
        })->values();

        return [
            'summary' => $summary,
            'students' => [
                'data' => $pagedStudents,
                'meta' => [
                    'current_page' => $page,
                    'per_page' => $perPage,
                    'total' => $totalStudents,
                    'last_page' => (int) max(1, ceil($totalStudents / $perPage)),
                ],
            ],
            'lessons' => $lessonStats,
        ];
    }

    public function classifyEnrollment(
        Enrollment $enrollment,
        Collection $userProgress,
        int $completedCount,
        int $totalLessons,
        Carbon $now
    ): string {
        if ($totalLessons > 0 && $completedCount >= $totalLessons) {
            return self::STATUS_COMPLETED;
        }

        if ($userProgress->isEmpty()) {
            if ($totalLessons === 0) {
                return self::STATUS_NOT_STARTED;
            }

            $enrolledAt = Carbon::parse($enrollment->enrolled_at ?? $enrollment->created_at);
            $daysSinceEnrolled = $enrolledAt->diffInDays($now);

            return $daysSinceEnrolled <= 3 ? self::STATUS_NOT_STARTED : self::STATUS_AT_RISK;
        }

        $lastActivity = $this->resolveLastActivity($enrollment, $userProgress);
        $daysInactive = $lastActivity->diffInDays($now);

        if ($daysInactive < 3) {
            return self::STATUS_ACTIVE;
        }

        if ($daysInactive <= 7) {
            return self::STATUS_AT_RISK;
        }

        return self::STATUS_STALLED;
    }

    private function resolveLastActivity(Enrollment $enrollment, Collection $userProgress): Carbon
    {
        if ($userProgress->isNotEmpty()) {
            $latest = $userProgress->max('updated_at');

            return Carbon::parse($latest);
        }

        return Carbon::parse($enrollment->enrolled_at ?? $enrollment->created_at);
    }
}
