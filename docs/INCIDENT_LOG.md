# Project Incident & Known-Problems Log

> **Consult before testing or modifying a feature.**  
> After resolving any bug or unexpected failure, log it here, add a mechanical regression check (test, lint rule, or hook) whenever possible, and run `/retro`.

---

## Logging Rules

1. **Reproduce First**: Add a failing test at the boundary before editing production code.
2. **Research Root Cause**: Confirm the underlying cause against `context7` / official framework docs rather than patching symptoms.
3. **Prefer Mechanical Guardrails Over Prose**: Whenever an issue can be caught by a test, static analyzer, contract check, or pre-commit hook, add that automated check and record it in the `Mechanical Guardrail` column.
4. **Mirror Cross-Repo Issues**: If an issue involves API contracts, auth cookies, or CORS/types between `backendCourse` and `frontend-course`, record the same `INC-XXX` entry in both repositories.

---

## Entry Template

```markdown
### INC-XXX: <Short Imperative Title>
- **Date**: YYYY-MM-DD
- **Area / Repo**: `frontend-course` | `backendCourse` | `Full-Stack`
- **Symptom**: What failed or behaved unexpectedly.
- **Root Cause**: Underlying technical cause verified in code/logs/docs.
- **Resolution & Reference**: Fix applied + official doc / ADR link.
- **Regression Test**: Exact test file / command verifying the fix stays green.
- **Mechanical Guardrail**: Automated test, lint rule, contract gate, or hook preventing recurrence (or `Judgement Call` if non-mechanical).
- **Retro Completed**: Yes | No
```

---

## Known Traps

### Known Trap: Time-Frozen Boundary Testing
- **Area / Repo**: `backendCourse`
- **Rule**: Freeze time via `Carbon::setTestNow()` in `setUp()` for inactivity, deadline, or expiration logic; update `updated_at` via direct query when simulating historical activity.

### Known Trap: Feature Barrel Export (`index.ts`)
- **Area / Repo**: `frontend-course`
- **Rule**: Re-export every new frontend component, hook, or query factory inside `src/features/<feature>/index.ts` to preserve module boundaries.

### Known Trap: PostgreSQL `notifications.data` Compatibility
- **Area / Repo**: `backendCourse`
- **Rule**: Do not use raw JSON `->` operators on Laravel's `notifications.data` column (`text` in PostgreSQL); filter in PHP or use a dedicated column.

### Known Trap: `k6` Performance & N+1 Guard
- **Area / Repo**: `backendCourse`
- **Rule**: For data-heavy or analytics endpoints, include a `tests/k6/<feature>.js` script enforcing `p(95) < 500ms` and minimal payload size.

---

## Recorded Incidents

### INC-006 — SUL-48 progress visibility and query growth

- **Date**: 2026-12-24
- **Area / Repo**: backendCourse, student in-progress lessons.
- **Symptom**: A paid lesson remained in the list after enrollment deletion. A per-item authorization fix executed 7 statements for one paid lesson and 64 for thirty.
- **Root Cause**: Progress was treated as current permission. Per-item enrollment and prerequisite checks then scaled with list length.
- **Fix**: Filter accessible lesson IDs before limiting results. Use the same approved enrollment query and evaluate previous-lesson completion within each course in curriculum order.
- **Mechanical Guardrail**: MyCoursesAndInProgressEdgeTest covers revocation, isolation, order and watch policy parity. QueryBudgetTest verifies returned IDs, at most eight statements and at most one extra statement for thirty lessons.

### INC-007 — SUL-48 worktree loaded the original checkout

- **Date**: 2026-12-24
- **Symptom**: A controller change appeared ineffective after temporary worktree loss.
- **Root Cause**: The shared vendor link resolved the original controller, confirmed via ReflectionClass.
- **Fix**: Relocate to persistent storage, install from composer.lock and restore the lost regression test.
- **Mechanical Guardrail**: Compare reflected controller, policy, lesson and test base paths with the worktree root before running tests. Verified manually in this recovery. No CI path assertion is installed.

### INC-001: Unchecked Branch Before Commit & Unapproved History Rewrite
- **Date**: 2026-11-30
- **Area / Repo**: `frontend-course` (`frontend-course-qa-docs` worktree)
- **Symptom**: Commit `d17b5d3` (`docs: tighten workflow gates`) landed on `fix/session-secret-prod-guard` instead of `docs/qa-testing-workflow`; AI then ran `git branch -f` + `git reset --mixed` without asking.
- **Root Cause**: The worktree stayed on `fix/session-secret-prod-guard` and the branch was not checked before commit.
- **Resolution & Reference**: Fast-forwarded `docs/qa-testing-workflow` to `d17b5d3` and restored `fix/session-secret-prod-guard` to `ad98528` (preserving untracked `session-secret.test.ts`).
- **Regression Test**: N/A (workflow/git-discipline incident).
- **Mechanical Guardrail**: Proposed Pre-Commit Branch Confirmation (`docs/TESTING_PROTOCOL.md`) and History-Changing Git Stop-Gate (`docs/FEATURE_WORKFLOW.md`).
- **Retro Completed**: No

### INC-002: Instructor Curriculum Tree Masked by Mocked `{ data: [...] }` Test vs `{ sections: [...] }` API
- **Date**: 2026-12-15
- **Area / Repo**: `Full-Stack` (`instructor-portal` / `InstructorSectionController`)
- **Symptom**: `/instructor/courses/[id]` always showed `"لم تقم بإضافة أي فصول أو وحدات بعد"` even when sections existed or were newly created.
- **Root Cause**: `getInstructorSections` checked `Array.isArray(data)` and `data.data` instead of `data.sections`, while `instructor-curriculum-and-tasks.test.ts` mocked `{ data: { data: [...] } }` and `instructor-portal` bypassed `api.generated.ts`.
- **Resolution & Reference**: Aligned `getInstructorSections` with `operations["instructorSection.index"]` (`ADR 0022` / `ADR 0023`).
- **Regression Test**: `frontend-course/src/features/instructor-portal/__tests__/instructor-curriculum-and-tasks.test.ts`, `frontend-course/src/types/__tests__/contract-audit.test.ts`.
- **Mechanical Guardrail**: OpenAPI type-level contract tests in `contract-audit.test.ts`.
- **Retro Completed**: Yes

### INC-004: 3-Way Task Schema & Grading Mismatch (`0%` Score) + Pre-Authorization Validation Leakage
- **Date**: 2026-12-15
- **Area / Repo**: `Full-Stack` (`TaskResource`, `TaskService`, `TaskRequest`, `UpdateTaskRequest`, `SubmitTaskRequest`, `TaskSection`)
- **Symptom**: Instructor-created MCQ tasks graded `0%` when submitted from `TaskSection`; `attempts_count` was missing from `TaskResource`; unauthorized callers got `422` instead of `403`.
- **Root Cause**: `InstructorLessonTaskEditor` saved `question` + numeric `correct_answer`, `TaskSection` submitted option text, `TaskService` only matched strict string/index equality, and FormRequests returned `authorize(): true`.
- **Resolution & Reference**: Normalized `TaskResource` (with `attempts_count`), updated `TaskService::isAnswerCorrect`, added `question` fallback in `TaskSection`, and enforced `Gate::allows` in FormRequest `authorize()`.
- **Regression Test**: `tests/Feature/Instructor/InstructorTaskTest.php`, `tests/Feature/TaskTest.php`.
- **Mechanical Guardrail**: Backend Pest feature tests (`InstructorTaskTest`, `TaskTest`).
- **Retro Completed**: Yes

### INC-005: Unconfigured HTTP Host Crash in `next/image` After Cover Upload + `PUT` Multipart Spec Drift
- **Date**: 2026-12-15
- **Area / Repo**: `Full-Stack` (`next.config.ts`, `instructor-portal`, `routes/api.php`)
- **Symptom**: Uploading a cover image locally stored `http://localhost/storage/...` and crashed `/instructor/courses/[id]` into `error.tsx`; route only accepted `PUT` instead of `Spec 03` `POST` + `_method: PUT`.
- **Root Cause**: `next.config.ts` only allowed `https` remotePatterns and `<Image>` omitted `unoptimized` for local HTTP URLs; frontend sent `PUT FormData` with manual `Content-Type`.
- **Resolution & Reference**: Enabled `Route::match(['PUT', 'PATCH', 'POST'], ...)` (`Spec 03`), updated frontend upload to `POST` + `_method: PUT`, allowed `http://localhost` / `127.0.0.1` in `next.config.ts`, and added `unoptimized`.
- **Regression Test**: `tests/Feature/Instructor/InstructorCourseMetadataUpdateTest.php`, `frontend-course/src/features/instructor-portal/__tests__/instructor-mutations-and-students.test.ts`.
- **Mechanical Guardrail**: `RoleEndpointMatrixTest` + `instructor-mutations-and-students.test.ts`.
- **Retro Completed**: Yes

---

## Open

- **`core.hooksPath` value discrepancy**: `docs/TESTING_PROTOCOL.md` Section 4 states `core.hooksPath = .vite-hooks/_`, while live `frontend-course/.git/config` uses `.vite-hooks`.
- **Untested `main`-branch block**: The `main`/`master` direct-commit guard in `.vite-hooks/pre-commit` and `.githooks/pre-commit` has not been runtime-tested yet.
