# Course Reviews & Ratings

**Status:** In Progress  
**Repos:** `backendCourse`, `frontend-course`

## Problem Statement
Students cannot rate or review courses, and prospective learners have no social proof (average rating and student feedback) on `/courses/[courseId]`.

## Solution
Add a `course_reviews` table and API endpoints in Laravel, and a `CourseReviewsSection` component at the bottom of `/courses/[courseId]` in Next.js.

## Eligibility & Business Rules
- **Free courses (`is_public = true`):** Any authenticated user can submit/update 1 review.
- **Paid courses (`is_public = false`):** Only users with an `approved` `Enrollment` for that course can submit/update 1 review.
- **Auto-publish:** Reviews are published immediately without admin moderation.
- **Rating bounds:** Integer `1..5`, optional `comment` (max 1000 chars).

## API Contract
- `GET /api/courses/{course}/reviews` (Public) -> `{ data: ReviewItem[], meta: { average_rating: number, total_reviews: number } }` (paginated, max 20).
- `POST /api/courses/{course}/reviews` (`auth:sanctum`) -> creates or updates the authenticated user's review (`updateOrCreate`). Returns `200`/`201`.

## Testing Decisions (Edge-Cases-First TDD)
- Unauthenticated `POST` returns `401`.
- Non-enrolled user `POST` on a paid course returns `403`.
- Authenticated user `POST` on a free course succeeds (`201`/`200`).
- Rating `< 1` or `> 5` returns `422`.
- Duplicate `POST` by same user updates existing review instead of creating a second row.
