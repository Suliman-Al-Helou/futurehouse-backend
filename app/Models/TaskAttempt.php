<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'task_id', 'answers', 'score', 'passed', 'attempted_at',
    ];

    protected $casts = [
        'answers' => 'array',
        'passed' => 'boolean',
        'attempted_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
