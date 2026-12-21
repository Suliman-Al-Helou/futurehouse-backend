<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Lesson;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class TaskRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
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

    /**
     * Shared nested validation rules for task questions.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function questionRules(): array
    {
        return [
            'questions.*' => ['required', 'array'],
            'questions.*.id' => ['sometimes'],
            'questions.*.type' => ['required', 'string', 'in:mcq,true_false,open'],
            'questions.*.question' => ['required_without:questions.*.text', 'nullable', 'string'],
            'questions.*.text' => ['required_without:questions.*.question', 'nullable', 'string'],
            'questions.*.options' => ['required_unless:questions.*.type,open', 'array'],
            'questions.*.options.*' => ['string'],
            'questions.*.correct_answer' => ['required_unless:questions.*.type,open'],
            'questions.*.explanation' => ['nullable', 'string'],
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'questions' => ['required', 'array', 'min:1'],
            ...self::questionRules(),
            'pass_percentage' => ['required', 'integer', 'min:1', 'max:100'],
            'max_attempts' => ['required', 'integer', 'min:1'],
        ];
    }
}
