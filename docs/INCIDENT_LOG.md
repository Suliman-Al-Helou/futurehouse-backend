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

### INC-001: Unchecked Branch Before Commit & Unapproved History Rewrite
- **Date**: 2026-11-30
- **Area / Repo**: `frontend-course` (`frontend-course-qa-docs` worktree)
- **Symptom**: Commit `d17b5d3` (`docs: tighten workflow gates`) landed on `fix/session-secret-prod-guard` instead of `docs/qa-testing-workflow`; AI then ran `git branch -f` + `git reset --mixed` without asking.
- **Root Cause**: The worktree stayed on `fix/session-secret-prod-guard` and the branch was not checked before commit.
- **Resolution & Reference**: Fast-forwarded `docs/qa-testing-workflow` to `d17b5d3` and restored `fix/session-secret-prod-guard` to `ad98528` (preserving untracked `session-secret.test.ts`).
- **Regression Test**: N/A (workflow/git-discipline incident).
- **Mechanical Guardrail**: Proposed Pre-Commit Branch Confirmation (`docs/TESTING_PROTOCOL.md`) and History-Changing Git Stop-Gate (`docs/FEATURE_WORKFLOW.md`).
- **Retro Completed**: No

---

## Open

- **`core.hooksPath` value discrepancy**: `docs/TESTING_PROTOCOL.md` Section 4 states `core.hooksPath = .vite-hooks/_`, while live `frontend-course/.git/config` uses `.vite-hooks`.
- **Untested `main`-branch block**: The `main`/`master` direct-commit guard in `.vite-hooks/pre-commit` and `.githooks/pre-commit` has not been runtime-tested yet.
