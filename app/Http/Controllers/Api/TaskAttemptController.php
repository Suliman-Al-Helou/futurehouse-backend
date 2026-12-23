<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TaskAttemptDetailResource;
use App\Models\TaskAttempt;
use Illuminate\Http\Request;

final class TaskAttemptController extends Controller
{
    public function show(Request $request, TaskAttempt $attempt): TaskAttemptDetailResource
    {
        abort_unless((int) $attempt->user_id === (int) $request->user()->id, 403);

        $attempt->loadMissing('task.lesson.section.course');

        return new TaskAttemptDetailResource($attempt);
    }
}
