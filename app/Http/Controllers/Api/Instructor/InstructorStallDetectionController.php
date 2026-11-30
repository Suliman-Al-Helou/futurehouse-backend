<?php

namespace App\Http\Controllers\Api\Instructor;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Services\StallDetectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class InstructorStallDetectionController extends Controller
{
    public function show(Request $request, Course $course, StallDetectionService $service): JsonResponse
    {
        Gate::authorize('manageAsInstructor', $course);

        $perPage = $request->integer('per_page', 20);
        $page = $request->integer('page', 1);

        return response()->json($service->analyzeCourse($course, $perPage, $page));
    }
}
