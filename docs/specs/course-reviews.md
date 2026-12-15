# Course Reviews & Ratings

**Status:** In Progress  
**Repos:** `backendCourse`, `frontend-course`

---

## Problem Statement

While basic course review endpoints and `CourseReviewsSection` exist, the current implementation has critical UX, trust, and design-system gaps on `/courses/[courseId]`:

1. **Weak social proof:** Only a small single-line average rating (`5 ★ (1 تقييم)`) is shown, with no 5-to-1 star distribution breakdown.
2. **Broken edit experience:** The review form defaults to `5` stars and an empty comment every time, without loading the authenticated student's existing review (`my_review`). Submitting an updated star rating risks silently wiping the previous comment.
3. **Hidden reviews beyond page 1:** The backend returns 10 reviews per page by default, while the frontend never passes `page` or `per_page` and provides no way to browse more reviews.
4. **Design system & edge-case defects (`DESIGN.md` / `/impeccable`):** Undersized submit button (`size="sm"` instead of `h-11` / `44px`), a two-column grid that leaves half the row blank when only one review exists, missing review dates, missing `dir="auto"` BiDi handling, raw amber star colors instead of semantic tokens, plain-text loading causing CLS, and no error recovery state (fetch errors fall through to the empty state).
5. **Trust & input gaps:** The course's assigned instructor is not prevented from reviewing their own course, whitespace-only comments are not normalized to `null`, and the review submission route has no dedicated rate limit.

## Solution

Upgrade the Course Reviews API and `CourseReviewsSection` together as a cohesive vertical slice:

1. Enrich `GET /api/courses/{course}/reviews` metadata with `rating_breakdown` (`"5".."1"` counts) and optional Sanctum-authenticated `my_review` (plus `is_mine` per item).
2. Harden `POST /api/courses/{course}/reviews` with an instructor self-review guard (`403`), comment trimming/normalization, and route throttling.
3. Redesign `CourseReviewsSection` using `infiniteQueryOptions` + `useInfiniteQuery` (`per_page=6`) with a "عرض المزيد" load-more flow, a rating summary + distribution bar card, pre-filled edit mode for `my_review`, adaptive layout for single vs multiple reviews, accessible long-comment clamping, layout-matched skeletons, explicit error recovery with retry, and strict adherence to `DESIGN.md` tokens and `44px` touch targets.

## User Stories

- As a **Visitor / Prospective Student**, I can see the overall average rating, total review count, and 5-to-1 rating distribution bars, read formatted dates and expandable comments, and click "عرض المزيد" to load 6 more reviews at a time without losing my place on the page.
- As an **Eligible Student** (authenticated on a free course, or with an `approved` enrollment on a paid course), when writing a first review I start with unselected stars so I choose intentionally; when updating an existing review, my previous stars and comment are pre-filled with a "تحديث التقييم" button and my card is clearly marked `"تقييمك"`.
- As a **Course Instructor**, I am blocked (`403`) from rating or reviewing a course I instruct so course social proof remains credible.
- As a **User on a Slow or Failing Network**, I see layout-preserving skeletons while loading and an actionable error banner with a retry button on failure instead of a misleading empty state.

## Implementation Decisions

### API Contract Shape

- **`GET /api/courses/{course}/reviews?page={n}&per_page={6..20}`** (Public route; resolves optional authenticated user via `auth('sanctum')->user()`):
  ```json
  {
    "data": [
      {
        "id": 1,
        "rating": 5,
        "comment": "string | null",
        "created_at": "ISO-8601 | null",
        "is_mine": true,
        "user": { "name": "string" }
      }
    ],
    "meta": {
      "average_rating": 4.5,
      "total_reviews": 12,
      "current_page": 1,
      "last_page": 2,
      "rating_breakdown": { "5": 8, "4": 2, "3": 1, "2": 1, "1": 0 },
      "my_review": {
        "id": 1,
        "rating": 5,
        "comment": "string | null",
        "created_at": "ISO-8601 | null"
      }
    }
  }
  ```
  - `rating_breakdown` always returns all keys `"5"` through `"1"` as integers (default `0`).
  - `my_review` is `null` for guests or authenticated users who have not reviewed the course.
  - `per_page` defaults to `10` server-side and is clamped to `1..20`; the frontend requests `per_page=6`.

- **`POST /api/courses/{course}/reviews`** (`auth:sanctum` + throttle):
  - Rejects `draft` courses (`404`).
  - Rejects the course's assigned instructor (`course.instructor_id === user.instructor?.id`) with `403`.
  - For paid courses (`!is_public`), requires an `approved` enrollment (`403` otherwise); free courses allow any authenticated non-instructor user.
  - Validates `rating` as required integer `1..5` and `comment` as nullable string max `1000` chars; trims `comment` and normalizes whitespace-only values to `null`.
  - Persists one review per `(course_id, user_id)` via `updateOrCreate` and returns `201` (created) or `200` (updated).

### Frontend Architecture & UI Decisions

- **Pagination & Cache Management:** Replace single-page `useQuery` with TanStack Query v5 `infiniteQueryOptions` and `useInfiniteQuery` (`initialPageParam: 1`, `getNextPageParam` using `meta.current_page < meta.last_page`). Invalidate the course's review queries after successful submission so averages, breakdowns, `my_review`, and ordered pages update cleanly.
- **Submission & Double-Submit Lock:** Preserve `useRef` concurrency lock alongside `mutation.isPending`. Initialize the star rating to `0` (unselected) when `my_review` is absent; require an explicit `1..5` choice before sending the mutation, showing an accessible inline error (`role="alert"`) if omitted. Sync form state from `my_review` when present and switch CTA copy to `"تحديث التقييم"`.
- **Layout, Tokens & BiDi (`DESIGN.md` / `/impeccable`):**
  - Summary header renders average score, review count, and 5-to-1 distribution bars using semantic tokens (`bg-card`, `border-border`, `text-warning` / `fill-warning`, `bg-primary`).
  - Review list switches from full-width card when `reviews.length === 1` to a two-column responsive grid for `2+` reviews.
  - Each card displays reviewer name, `"تقييمك"` badge when `is_mine` is true, formatted Arabic date, star rating, and `dir="auto"` comment with 4-line clamp and an accessible expand/collapse toggle for long text.
  - Form submit button uses `h-11` (`44px`) and `rounded-xl`; star buttons retain `min-h-[44px] min-w-[44px]`; comment textarea uses `dir="auto"`, `focus:border-primary`, and a live character counter (`0 / 1000`).
  - Loading renders layout-matched skeletons (`motion-reduce:animate-none`); query errors render an actionable retry UI rather than the empty state.

## Testing Decisions (Edge-Cases-First TDD)

- **Backend Feature Tests:**
  - `rating_breakdown` initializes `"5".."1"` to `0` on an unreviewed course and aggregates mixed ratings accurately across all reviews (not just page 1).
  - `my_review` and `is_mine` return `null` / `false` for guests and non-reviewers, and return the user's review + `is_mine: true` when authenticated via Sanctum on `GET`.
  - `per_page` clamping (`0` -> `1`, `50` -> `20`) and multi-page slicing (`page=2`).
  - Course's own instructor receives `403` on `POST` (for both free and paid courses).
  - Pending or rejected paid-course enrollment still receives `403` on `POST`.
  - Whitespace-only `comment: "   "` normalizes to `null` in the database.
  - Rate-limiting returns `429` when request threshold is exceeded.
- **Frontend Component & Query Tests:**
  - Loading skeleton renders without empty-state flash; error state renders retry button and triggers `refetch` without showing the empty state.
  - Rating summary renders `average_rating`, `total_reviews`, and 5-to-1 `rating_breakdown` bars.
  - Single review avoids empty half-row layout; review date, `"تقييمك"` badge, and long-comment expand/collapse toggle work accessibly.
  - Unselected stars block submit with `role="alert"` validation message when `my_review` is `null`; existing `my_review` pre-fills stars and comment and switches CTA to `"تحديث التقييم"`.
  - Double-submit lock blocks duplicate `POST` calls; "عرض المزيد" calls `fetchNextPage` when `hasNextPage` is true and hides on the final page.

## Out of Scope

- Deleting reviews (`DELETE`), helpfulness votes, or instructor replies to reviews.
- Admin moderation queue or review reporting/flagging.
- Filtering or sorting reviews by star rating or search keyword.
- Synchronizing the denormalized `courses.rating` column automatically outside this endpoint.
