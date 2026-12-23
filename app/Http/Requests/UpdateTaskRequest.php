<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        $lesson = $this->route('lesson');
        if ($lesson instanceof Lesson) {
            $course = $lesson->section?->course;
            if (! $course) {
                return true; // Let controller handle 404
            }

            return Gate::allows('manageAsInstructor', $course);
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'questions' => ['required', 'array', 'min:1'],
            ...TaskRequest::questionRules(),
            'pass_percentage' => ['sometimes', 'numeric', 'min:1', 'max:100'],
            'max_attempts' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'questions.required' => 'الأسئلة مطلوبة',
            'questions.array' => 'الأسئلة يجب أن تكون قائمة',
        ];
    }
}
