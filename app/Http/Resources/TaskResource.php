<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Task;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    public function toArray($request): array
    {
        /** @var Task $task */
        $task = $this->resource;
        $rawQuestions = $this->questions;

        return [
            'id' => $this->id,
            'lesson_id' => $this->lesson_id,
            'questions' => $this->normalizeQuestions(is_array($rawQuestions) ? $rawQuestions : []),
            'pass_percentage' => $this->pass_percentage,
            'max_attempts' => $this->max_attempts,
            'attempts_count' => (int) ($task->attempts_count ?? $task->attempts()->count()),
        ];
    }

    /**
     * Normalize stored questions (supporting both Instructor and Admin/Seeder formats).
     *
     * @param  array<int, array<string, mixed>>  $questions
     * @return array<int, array<string, mixed>>
     */
    private function normalizeQuestions(array $questions): array
    {
        $list = array_values($questions);

        return array_map(function (array $q, int $index): array {
            $type = $q['type'] ?? 'mcq';
            $options = is_array($q['options'] ?? null) ? array_values($q['options']) : [];

            $normalized = array_merge($q, [
                'id' => $q['id'] ?? $index + 1,
                'type' => $type,
                'question' => $q['question'] ?? $q['text'] ?? '',
                'options' => $options,
            ]);

            if ($type !== 'open' && array_key_exists('correct_answer', $q)) {
                $normalized['correct_answer'] = $this->normalizeCorrectAnswer($q['correct_answer'], $options);
            }

            return $normalized;
        }, $list, array_keys($list));
    }

    /**
     * Normalize correct_answer to a zero-based option index when possible.
     *
     * @param  array<int, mixed>  $options
     */
    private function normalizeCorrectAnswer(mixed $rawCorrect, array $options): mixed
    {
        if (is_int($rawCorrect) || (is_numeric($rawCorrect) && (string) (int) $rawCorrect === trim((string) $rawCorrect))) {
            return (int) $rawCorrect;
        }

        if (! is_string($rawCorrect) || $options === []) {
            return $rawCorrect;
        }

        $exactIndex = array_search($rawCorrect, $options, true);
        if ($exactIndex !== false) {
            return (int) $exactIndex;
        }

        $needle = mb_strtolower(trim($rawCorrect));
        foreach ($options as $idx => $option) {
            if (is_scalar($option) && mb_strtolower(trim((string) $option)) === $needle) {
                return (int) $idx;
            }
        }

        return $rawCorrect;
    }
}
