<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Course;
use App\Models\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Enrollment
 *
 * @property-read Course|null $course
 */
class StudentEnrollmentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'course_id' => $this->course_id,
            'status' => $this->status,
            'enrolled_at' => $this->enrolled_at,
            'created_at' => $this->created_at,
            'course' => $this->course ? [
                'id' => $this->course->id,
                'title' => $this->course->title,
                'cover_image' => $this->course->cover_image,
                'total_duration' => $this->course->total_duration,
                'students_count' => $this->course->students_count ?? 0,
                'next_lesson_id' => $this->course->getAttribute('next_lesson_id'),
            ] : null,
        ];
    }
}
