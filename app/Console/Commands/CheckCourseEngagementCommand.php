<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use App\Models\UserLessonProgress;
use App\Notifications\EngagementStallNotification;
use App\Services\StallDetectionService;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;

class CheckCourseEngagementCommand extends Command
{
    protected $signature = 'courses:check-engagement';

    protected $description = 'Evaluate course enrollments and notify not_started, at_risk, and stalled students.';

    public function handle(StallDetectionService $stallService): int
    {
        $now = Carbon::now();
        $notified = 0;

        Course::query()
            ->with(['sections.lessons' => fn ($q) => $q->where('is_published', true)])
            ->chunkById(50, function ($courses) use ($now, $stallService, &$notified) {
                foreach ($courses as $course) {
                    $lessonIds = $course->sections->flatMap->lessons->pluck('id');
                    $totalLessons = $lessonIds->count();

                    if ($totalLessons === 0) {
                        continue;
                    }

                    $enrollments = Enrollment::query()
                        ->where('course_id', $course->id)
                        ->where('status', 'approved')
                        ->with('user')
                        ->get();

                    $userIds = $enrollments->pluck('user_id')->filter()->unique();
                    if ($userIds->isEmpty()) {
                        continue;
                    }

                    $progressByUser = UserLessonProgress::query()
                        ->whereIn('lesson_id', $lessonIds)
                        ->whereIn('user_id', $userIds)
                        ->get()
                        ->groupBy('user_id');

                    $existingByUser = DatabaseNotification::query()
                        ->where('type', EngagementStallNotification::class)
                        ->where('notifiable_type', User::class)
                        ->whereIn('notifiable_id', $userIds)
                        ->get(['notifiable_id', 'data'])
                        ->groupBy('notifiable_id');

                    foreach ($enrollments as $enrollment) {
                        if (! $enrollment->user) {
                            continue;
                        }

                        $userProgress = $progressByUser->get($enrollment->user_id, collect());
                        $completedCount = $userProgress->where('completed', true)->count();

                        $status = $stallService->classifyEnrollment(
                            $enrollment,
                            $userProgress,
                            $completedCount,
                            $totalLessons,
                            $now
                        );

                        if (! in_array($status, [
                            StallDetectionService::STATUS_NOT_STARTED,
                            StallDetectionService::STATUS_AT_RISK,
                            StallDetectionService::STATUS_STALLED,
                        ], true)) {
                            continue;
                        }

                        $alreadyNotified = $existingByUser->get($enrollment->user_id, collect())
                            ->contains(fn ($n) => ($n->data['course_id'] ?? null) === $course->id
                                && ($n->data['engagement_status'] ?? null) === $status);

                        if ($alreadyNotified) {
                            continue;
                        }

                        $enrollment->user->notify(new EngagementStallNotification($course, $status));
                        $notified++;
                    }
                }
            });

        $this->info("Dispatched {$notified} engagement notifications.");

        return self::SUCCESS;
    }
}
