<?php

namespace App\Models;

use App\Models\Concerns\ClearsCacheOnChange;
use App\Support\ContentCache;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder;

class Lesson extends Model
{
    use ClearsCacheOnChange, HasFactory;

    public const WATCH_PERCENT_THRESHOLD = 80;

    public static function flushCache(): void
    {
        ContentCache::forgetCourses();
    }

    protected $fillable = [
        'section_id', 'title', 'description',
        'video_id', 'video_provider', 'duration', 'order', 'is_preview', 'is_published',
    ];

    protected $casts = [
        'is_preview' => 'boolean',
        'is_published' => 'boolean',
        'duration' => 'integer',
        'order' => 'integer',
    ];

    /**
     * @return BelongsTo<Section, $this>
     */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /**
     * @return HasOne<Task, $this>
     */
    public function task(): HasOne
    {
        return $this->hasOne(Task::class);
    }

    /**
     * @return HasMany<UserLessonProgress, $this>
     */
    public function progress(): HasMany
    {
        return $this->hasMany(UserLessonProgress::class);
    }

    public function getCourse(): Course
    {
        return $this->section->course;
    }

    public function isPreview(): bool
    {
        return (bool) $this->is_preview;
    }

    /** Match previousLesson ordering, including ties across sections and lessons. */
    public static function unlockedLessonIds(User $user): Builder
    {
        // Keep every prerequisite in a candidate course, even lessons without progress.
        $courses = UserLessonProgress::query()
            ->join('lessons', 'lessons.id', '=', 'user_lesson_progress.lesson_id')
            ->join('sections', 'sections.id', '=', 'lessons.section_id')
            ->where('user_lesson_progress.user_id', $user->id)
            ->where('user_lesson_progress.completed', false)
            ->select('sections.course_id');

        $sequence = self::query()
            ->whereIn('sections.course_id', $courses)
            ->join('sections', 'sections.id', '=', 'lessons.section_id')
            ->select('lessons.id')
            ->selectRaw('lag(lessons.id) over (partition by sections.course_id
                order by sections."order", sections.id, lessons."order", lessons.id) as previous_id');

        return self::query()->getQuery()->newQuery()
            ->fromSub($sequence, 'sequence')
            ->select('sequence.id')
            ->whereNull('previous_id')
            ->orWhereIn('previous_id', UserLessonProgress::query()
                ->select('lesson_id')->where('user_id', $user->id)->where('completed', true));
    }

    public function previousLesson(): ?Lesson
    {
        $section = $this->section;

        if ($section === null) {
            return null;
        }

        return self::query()
            ->select('lessons.*')
            ->join('sections', 'sections.id', '=', 'lessons.section_id')
            ->where('sections.course_id', $section->course_id)
            ->where(function ($query) use ($section): void {
                $query->where('sections.order', '<', $section->order)
                    ->orWhere(function ($q) use ($section): void {
                        $q->where('sections.order', $section->order)
                            ->where('sections.id', '<', $section->id);
                    })
                    ->orWhere(function ($q) use ($section): void {
                        $q->where('lessons.section_id', $section->id)
                            ->where(function ($lq): void {
                                $lq->where('lessons.order', '<', $this->order)
                                    ->orWhere(function ($tie): void {
                                        $tie->where('lessons.order', $this->order)
                                            ->where('lessons.id', '<', $this->id);
                                    });
                            });
                    });
            })
            ->orderByDesc('sections.order')
            ->orderByDesc('sections.id')
            ->orderByDesc('lessons.order')
            ->orderByDesc('lessons.id')
            ->first();
    }

    public function isCompletedBy(User $user): bool
    {
        return $this->progress()
            ->where('user_id', $user->id)
            ->where('completed', true)
            ->exists();
    }

    public function isWatchUnlockedFor(User $user): bool
    {
        $progress = $this->progress()
            ->where('user_id', $user->id)
            ->first();

        return $progress !== null && (float) $progress->watched_percent >= self::WATCH_PERCENT_THRESHOLD;
    }

    public function isUnlockedFor(User $user): bool
    {
        $previous = $this->previousLesson();

        return $previous === null || $previous->isCompletedBy($user);
    }
}
