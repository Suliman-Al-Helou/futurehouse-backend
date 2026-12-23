<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Task extends Model
{
    use HasFactory;

    protected $fillable = [
        'lesson_id', 'questions',
        'pass_percentage', 'max_attempts', 'cooldown_minutes',
    ];

    protected $casts = [
        'questions' => 'array',
    ];

    /**
     * المهمة تنتمي لدرس
     *
     * @return BelongsTo<Lesson, $this>
     */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    /**
     * محاولات الطلاب
     *
     * @return HasMany<TaskAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(TaskAttempt::class);
    }
}
