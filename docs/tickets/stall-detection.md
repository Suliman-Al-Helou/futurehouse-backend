# Tickets: Course Stall & Drop-off Detection (`SUL-18`)

- **Parent Spec:** [stall-detection.md](../specs/stall-detection.md)
- **Linear Parent Issue:** `SUL-18`

## Phased Breakdown

1. **`SUL-19` — [Backend] Engagement State Machine & Instructor Drop-off Analytics API**
   - Status: Backlog
   - Scope: `Enrollment Engagement Status` classification, deterministic sequential `Drop-off Point`, Instructor-scoped endpoints (summary, student-level, lesson-level, video timestamp-level), and edge-cases-first TDD.
2. **`SUL-20` — [Frontend] Instructor Drop-off & Engagement Dashboard**
   - Status: Backlog
   - Scope: `TanStack Query v5` `queryOptions` factories, 3-layer feature pattern, 3 measurement views, `impeccable` 4-step lifecycle, and `api-contract-sync`.
3. **`SUL-21` — [Backend] Automated Engagement & Stall Notifications**
   - Status: Backlog
   - Scope: Daily scheduled evaluation, notifications for `Not Started`, `At Risk`, and `Stalled`, excluding `Completed`/`Active`, with deduplication tests.
