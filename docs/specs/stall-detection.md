# Spec: Course Stall & Drop-off Detection (اكتشاف التوقف)

**Status:** Completed  
**Target Audience:** Instructor (المدرب) & System (Automated Notifications)  
**Date:** 2026-11-28  

---

## Problem Statement

Instructors currently have no visibility into where students lose momentum or drop off in their courses. Without knowing which students are disengaging, which lessons cause the most drop-offs, or at what timestamp inside a video students stop watching, any content improvement or student re-engagement effort is pure guesswork.

## Solution

Provide an **Instructor-facing Drop-off & Engagement Analytics** capability paired with **System-level Engagement Classification** per enrollment:
1. Classify every non-completed enrollment into one of 4 mutually exclusive engagement states (`Not Started`, `Active`, `At Risk`, `Stalled`), plus `Completed` (100% finished, excluded from alerts).
2. Surface three measurement levels to the instructor:
   - **Student-level:** List of `At Risk` / `Stalled` students, their current state, days inactive, and their exact drop-off lesson.
   - **Lesson-level:** Drop-off count/rate per lesson (identifying bottleneck lessons).
   - **Video Timestamp-level:** Where students stop watching inside video lessons (`VideoAsset` lessons).
3. Enable the system to trigger automated notifications for `Not Started` (reminder), `At Risk` (شبه خامل), and `Stalled` (خامل) states.

## User Stories

1. As an **Instructor**, I want to see a summary of my course's enrolled students grouped by Engagement Status (`Active`, `At Risk`, `Stalled`, `Not Started`, `Completed`), so that I can immediately gauge course health.
2. As an **Instructor**, I want to view a list of `At Risk` and `Stalled` students with the exact lesson they stopped at and days since last activity, so that I can follow up with them.
3. As an **Instructor**, I want to see drop-off counts per lesson across the curriculum, so that I can identify which lessons or tasks are causing students to quit.
4. As an **Instructor**, I want to see the video timestamp distribution (or average drop-off minute) for video lessons, so that I can pinpoint the exact moment in a video where students lose interest.
5. As an **Instructor**, I want students who completed 100% of the course to be marked `Completed` and excluded from `Stalled` / `At Risk` counts, so that my drop-off metrics are not polluted by graduates.
6. As an **Instructor**, I want a student who has been enrolled for `<= 3` days without opening Lesson 1 to be classified as `Not Started` (and `At Risk` if `> 3` days), so that I can distinguish new enrollments from genuinely disengaging students.
7. As a **System**, I want to evaluate enrollment engagement states deterministically, so that I can dispatch automated re-engagement notifications (`Not Started`, `At Risk`, `Stalled`) without spamming `Completed` or `Active` students.
8. As an **Instructor**, I want only my own courses' drop-off data to be accessible to me, so that other instructors' course analytics remain isolated.

## Implementation Decisions

- **Engagement State Machine (Per Enrollment):**
  - `Completed`: 100% of current course lessons completed.
  - `Not Started`: `0` lessons opened AND `days_since_enrolled <= 3`.
  - `Active`: `days_since_last_activity < 3`.
  - `At Risk`: `3 <= days_since_last_activity <= 7` (or `0` lessons opened and `days_since_enrolled > 3`, or new lesson added `> 3` days ago without interaction).
  - `Stalled`: `days_since_last_activity > 7`.
- **Sequential Drop-off Point:** Because lessons unlock sequentially, a student's drop-off lesson is deterministically their first incomplete lesson.
- **Video Timestamp Tracking:** Video progress updates must persist `last_position_seconds` (throttled to at most once every 5 seconds per engineering standards) on `UserLessonProgress` for lessons backed by a `VideoAsset`. Non-video lessons (e.g., `Task`, `ZoomMeeting`) track lesson-level completion/drop-off only.
- **Authorization Boundary:** Analytics endpoints are strictly scoped to the authenticated `Instructor` owning the course (not Admin-only, not public).
- **Input Bounds:** All list endpoints (stalled students, lesson drop-offs) enforce pagination/upper limits (max 50 per page).

## Testing Decisions

- **Boundary & State Transition Tests (Backend):** Test exact day thresholds (`2.9` vs `3.0` vs `7.0` vs `7.1` days) for `Not Started`, `Active`, `At Risk`, and `Stalled`, plus `Completed` exclusion.
- **Authorization Isolation Tests:** Verify an instructor cannot view drop-off analytics for another instructor's course (`403 Forbidden`).
- **Video Position Persistence & Throttling:** Verify `last_position_seconds` updates accurately and respects rate/throttle bounds.
- **Frontend:** Verify `Instructor` drop-off dashboard renders the 3 measurement levels cleanly with `TanStack Query v5` `queryOptions` factories.

## Out of Scope

- **Task Performance Analytics** (measuring how long a student took to solve a `Task` vs instructor's estimated duration) — deferred to `docs/FUTURE_FEATURES.md`.
- **Admin-wide cross-instructor drop-off dashboard** (this feature is Instructor-scoped).
- **Custom per-instructor threshold configuration** (thresholds are fixed at 3 and 7 days for MVP).

## Further Notes

- Automated notification delivery (Email/Push/In-app) will consume the Engagement Status classification defined here; notification templates and scheduling will be broken into a dedicated ticket.
