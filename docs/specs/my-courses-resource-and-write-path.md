# My Courses Read-Only & Student Enrollment API Resource

**Status:** Completed
**Repos:** `backendCourse` (OpenAPI contract `public/api.json` synced to `frontend-course`)

## Problem Statement
`GET /api/my-courses` currently violates HTTP GET idempotency and data-exposure boundaries in two ways:
1. It executes a write side-effect (`Enrollment::firstOrCreate` loop) to backfill free-course enrollments whenever a student has lesson progress, causing DB writes and conditional N+1 queries on a read endpoint.
2. It serializes raw Eloquent `Enrollment` and `Course` models directly via `response()->json($enrollments)`, leaking internal/unused columns (`user_id`, `updated_at`, `deleted_at`, and full `Course` fields) instead of using a dedicated API Resource.

## Solution
1. Remove the free-course enrollment backfill loop from `GET /api/my-courses` so the endpoint is strictly read-only, relying on existing write paths (`POST /api/lessons/{id}/progress` and `POST /api/courses/{course}/enroll`) to record free-course enrollments.
2. Introduce a dedicated `StudentEnrollmentResource` for `GET /api/my-courses` that exposes only the fields required by the student UI while preserving the unwrapped JSON array `[...]` response contract.

## User Stories
- As a Student, when I watch a free course lesson (`POST /api/lessons/{id}/progress`) or enroll (`POST /api/courses/{course}/enroll`), my enrollment is persisted on the write path so it appears in `GET /api/my-courses`.
- As a Student, `GET /api/my-courses` returns my enrolled courses cleanly without triggering hidden database writes or exposing internal user/course columns.
- As a Maintainer, admin enrollment endpoints continue using the admin `EnrollmentResource` without any contract regression.

## Implementation Decisions
- **Read-Only `GET /api/my-courses`:** Remove the `Enrollment::firstOrCreate` backfill loop from the `myCourses` handler. Free-course enrollment creation remains on the write paths (`POST /api/lessons/{id}/progress` and `POST /api/courses/{course}/enroll`).
- **Dedicated Student Resource (`StudentEnrollmentResource`):** Separate student serialization from the admin `EnrollmentResource` (which exposes `student_name`, `student_email`, and `user`).
- **Response Contract Shape (`GET /api/my-courses` -> `200 OK`, unwrapped JSON array):**
  ```json
  [
    {
      "id": 1,
      "course_id": 10,
      "status": "approved",
      "enrolled_at": "2026-12-03T12:00:00.000000Z",
      "created_at": "2026-12-03T12:00:00.000000Z",
      "course": {
        "id": 10,
        "title": "Course Title",
        "cover_image": "https://...",
        "total_duration": 120,
        "students_count": 42,
        "next_lesson_id": 55
      }
    }
  ]
  ```
- **Unwrapped Collection:** Return an unwrapped JSON array `[...]` (`response()->json(StudentEnrollmentResource::collection($enrollments))`) to preserve backwards compatibility with existing backend tests and frontend consumers.
- **No Sensitive/Unused Columns:** Omit `user_id`, `user`, `updated_at`, `deleted_at`, and unused `Course` columns (`description`, `what_you_learn`, `requirements`, `target_audience`, etc.).

## Testing Decisions (Edge-Cases-First TDD)
- **Read-Only Guarantee:** When a student has `UserLessonProgress` for a free course without an `Enrollment` row, calling `GET /api/my-courses` does **not** insert any `enrollments` row.
- **Write-Path Backfill & Filtering:** In `MyCoursesAndInProgressEdgeTest`, trigger progress via `POST /api/lessons/{id}/progress` for the free course, then verify `GET /api/my-courses`, `?type=free`, `?type=paid`, and `GET /api/lessons/in-progress` all behave as expected.
- **Resource Shape & Data-Exposure Guard:** Assert `GET /api/my-courses` returns only the exact whitelisted `StudentEnrollmentResource` keys (`id`, `course_id`, `status`, `enrolled_at`, `created_at`, `course.{id,title,cover_image,total_duration,students_count,next_lesson_id}`) and does **not** expose `user_id`, `deleted_at`, `user`, or unused `Course` attributes.
- **Existing Matrix & Soft-Delete Coverage:** Confirm `RoleEndpointMatrixTest`, `BolaProtectionTest`, `EnrollmentTest`, and `CourseTest` remain green.

## Out of Scope
- Refactoring `GET /api/courses/{id}/progress-summary` (`ProgressController::courseSummary`), which also contains an `Enrollment::create` inside a `GET` handler (tracked as a follow-up item).
- Handling soft-deleted free-course enrollments in `POST /api/lessons/{id}/progress`.
- Other `student-courses.md` open items (#1, #2, #5–#9).
