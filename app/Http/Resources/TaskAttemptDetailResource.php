<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\TaskAttempt;
use App\Services\TaskService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TaskAttempt */
final class TaskAttemptDetailResource extends JsonResource
{
    public static $wrap = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var TaskAttempt $attempt */
        $attempt = $this->resource;
        $task = $attempt->task;
        $lesson = $task?->lesson;
        $course = $lesson?->section?->course;

        $rawQuestions = is_array($task?->questions) ? array_values($task->questions) : [];
        $userAnswers = is_array($attempt->answers) ? $attempt->answers : [];
        $passed = (bool) $attempt->passed;

        $questions = [];
        foreach ($rawQuestions as $index => $q) {
            if (! is_array($q)) {
                continue;
            }
            $qId = (string) ($q['id'] ?? $index + 1);
            $options = is_array($q['options'] ?? null) ? array_values($q['options']) : [];
            $studentAnswer = $userAnswers[$qId] ?? (is_numeric($qId) ? ($userAnswers[(int) $qId] ?? null) : null);
            $correctAnswer = $q['correct_answer'] ?? null;
            $isCorrect = $correctAnswer !== null && TaskService::isAnswerCorrect($studentAnswer, $correctAnswer, $options);

            $row = [
                'id' => $q['id'] ?? ($index + 1),
                'question' => (string) ($q['question'] ?? $q['text'] ?? ''),
                'options' => $options,
                'student_answer' => $studentAnswer,
                'is_correct' => $isCorrect,
            ];

            // Strict reveal policy: omit correct_answer on failed attempts.
            if ($passed && $correctAnswer !== null) {
                $row['correct_answer'] = $correctAnswer;
            }

            $questions[] = $row;
        }

        return [
            'id' => (int) $attempt->id,
            'task_id' => (int) $attempt->task_id,
            'lesson_id' => (int) ($lesson?->id ?? 0),
            'course_id' => (int) ($course?->id ?? 0),
            'lesson_number' => (int) ($lesson?->order ?? 0),
            'lesson_title' => (string) ($lesson?->title ?? ''),
            'course_title' => (string) ($course?->title ?? ''),
            'course_cover_image' => $course?->cover_image,
            'score' => (int) $attempt->score,
            'passed' => $passed,
            'date' => $attempt->created_at?->format('Y/n/j') ?? '',
            'questions' => $questions,
        ];
    }
}
