# Feature Development Workflow (Living Document)

> **Mandatory for every new feature** across `frontend-course` and `backendCourse`.  
> This is a **living document**: as we discover new patterns, constraints, or lessons learned while moving forward in the project, we append them here.

---

## Standard 4-Step Feature Lifecycle

1. **Grilling (`/grill-with-docs`)**
   - Resolve all architectural, security, and UX ambiguities before writing any code.
   - Do not assume decisions; verify library/framework best practices via `context7` and codebase state.

2. **To-Spec (`/to-spec`)**
   - Synthesize the agreed decisions into a structured spec (Problem Statement, Solution, User Stories, Implementation Decisions, Testing Decisions, Out of Scope).
   - **Dual-Sync Constraint**: Every spec MUST be saved **both**:
     - In the project under `docs/specs/`
     - In **Linear** (`@[plugin:linear]`) on the corresponding issue(s).

3. **To-Ticket (`docs/tickets/` + Linear)**
   - Break the spec into phased, actionable tickets in **Linear** (checking for existing issues first to avoid duplicates) and reference them in `docs/tickets/` when applicable.

4. **TDD — Tests First (`/tdd`)**
   - Write failing tests at the highest seams first (**Red**), implement the minimal code to pass (**Green**), and refactor cleanly (**Refactor**).

---

## Documentation & Linear Constraints
- Always check existing Linear issues before creating new ones; modify existing issues when they already cover the scope.
- Keep `Implementation Decisions` in specs free of volatile file paths or raw code snippets unless encoding a precise contract/schema.
- Every new rule discovered during development should be appended to this file so the workflow evolves with the project.
- **Deferred Features Log (`docs/FUTURE_FEATURES.md`)**: Any out-of-scope or secondary ideas discovered during `Grilling` or `To-Spec` MUST be recorded immediately in `docs/FUTURE_FEATURES.md` to preserve YAGNI without losing future ideas.
- **Stage-by-Stage Workflow Evolution**: At the end of every workflow stage, the agent MUST propose one concrete improvement to `FEATURE_WORKFLOW.md` (and apply it upon user approval).
- **Edge-Cases-First TDD**: Write edge-case & boundary tests first (auth isolation, threshold boundaries, race/flush conditions) in both `frontend-course` and `backendCourse` before writing any implementation code.
- **Root-Cause Reproduction Test**: For bug-fix tickets, add a failing reproduction test at the exact boundary (backend policy + frontend event flush) before editing production code.
- **Dual-Sync Completion Gate**: A ticket is only considered complete when its tests pass AND both the Linear issue (`Done`) and `docs/specs/<ticket>.md` (`Status: Completed`) are updated.
- **Cross-Repo Contract Verification**: For any ticket touching API payloads or tenant/course settings, verify the backend Resource/FormRequest contract against the frontend TypeScript types before marking the ticket Done.
- **Full-Suite Pre-Push Gate**: Before any `git push`, always run the **full** suite (`vp check && vp test` in frontend, `php artisan test` in backend) — never a filtered subset.
- **Time-Frozen Boundary Testing**: For time-based logic (inactivity, deadlines, expirations), freeze time via `Carbon::setTestNow()` in `setUp()` and update `updated_at` via direct query when simulating historical activity.
- **Feature Barrel Export (`index.ts`)**: Every new frontend component, hook, or query factory inside `src/features/<feature>/` MUST be re-exported from the feature's `index.ts` to preserve module boundaries.
- **PostgreSQL `notifications.data` Compatibility**: Do not use raw JSON `->` operators on Laravel's `notifications.data` column (stored as `text` in PostgreSQL); filter in PHP or use a dedicated column.
- **Post-Feature Verification & Error-Discovery Summary**: Upon completing any feature, always provide a final summary covering: (1) what was built, (2) exact commands/steps to test and verify it, and (3) expected vs. unexpected edge-case errors to watch for.
- **`k6` Performance & N+1 Guard**: For data-heavy or analytics endpoints, include a `k6` load test script (`tests/k6/<feature>.js`) enforcing `p(95) < 500ms` and minimal payload size to surface N+1 queries and over-fetching before release.
