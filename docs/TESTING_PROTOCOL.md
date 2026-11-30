# Testing, QA & Release Protocol

> **Mandatory gate** before verifying any existing MVP feature, merging new work, or committing code across `frontend-course` and `backendCourse`.

---

## 1. Session-Start Branch Gate

On turn 1 of every session:
1. Run `git status -sb` in **both** `frontend-course` and `backendCourse`.
2. Ask the user: **"Create a new branch `<type>/<SUL-XX>-<short-kebab-summary>` from `main`, or stay on the current branch?"**
3. Provide a clear recommendation and reason (recommend a **new branch** whenever the task scope differs from the active branch's Linear ID or working tree has unrelated changes).

---

## 2. Pre-Test Triage & Decision Verification

Execute in strict order before writing tests or production fixes:

1. **Incident & Precedent Check**:
   - Read `docs/INCIDENT_LOG.md` for known traps in the target area.
   - Read relevant `docs/adr/` (frontend), `decisions.md` (backend), and `GLOSSARY.md`.
2. **Layer 0 — Risk Triage (`P0` / `P1` / `P2`)**:
   - `P0` (Mandatory deep verification): Auth/Sessions, Role/BOLA/IDOR, Video Gating/HLS/YouTube security, Enrollments, Data Integrity.
   - `P1`: Student Learning Progress, Tasks/Exams, Instructor Portal, Notifications, Reviews.
   - `P2`: Static pages, SEO, cosmetic UI.
3. **Layer 1 — `/ponytail` Scope Minimizer**:
   - Identify the smallest complete test/change that covers the behavior and its failure modes. Never drop security, trust-boundary validation, accessibility, or data-loss checks.
4. **Layer 2 — Evidence Check & `/grill-with-docs` (When Unsettled)**:
   - Verify whether the feature's tested behavior matches an approved spec in `docs/specs/` and `context7` / official docs.
   - If architectural behavior is undocumented or disputed, **STOP** and run `/grill-with-docs` -> `/to-spec` (`docs/specs/` + Linear) -> `/to-tickets` (Linear) before coding.
   - If behavior is settled and you are verifying or fixing a bug, proceed directly to Step 3 (`Red -> Green -> Refactor`).

---

## 3. Layered Test Execution Matrix

Run the layers matching the scope of the feature under test:

### Layer A — Backend Verification (`backendCourse`)
- **Code Style**: `vendor/bin/pint --test`
- **Static Analysis**: `vendor/bin/phpstan analyse --memory-limit=1G`
- **Full Test Suite**: `php artisan test`
- **Authorization Matrix Check**: Confirm every route under `routes/api.php` has `(guest, student, admin)` coverage in `tests/Feature/Auth/RoleEndpointMatrixTest.php`.
- **Performance / N+1 Check** *(when touching list/analytics/media queries)*: Run `QueryBudgetTest` and relevant `tests/k6/*.js` script (`p(95) < 500ms`).

### Layer B — Cross-Repo Contract Parity
- Whenever backend routes, `FormRequest` validation, or `API Resource` fields change:
  1. Regenerate OpenAPI spec (`backendCourse/public/api.json`).
  2. Run `npm run sync:types` in `frontend-course`.
  3. Verify `npm run check:contracts` exits `0`.

### Layer C — Frontend Verification (`frontend-course`)
- **Toolchain & Contract Check**: `npm run check` (`check-contracts.mjs` + `vp check`)
- **Unit & Integration Tests**: `npm test` (`vitest run`)
- **Production Build Check**: `npm run build`
- **E2E Verification** *(required ONLY for `P0` flows)*: `npm run test:e2e` (`playwright test`)
- **Browser & Runtime Audit** *(required ONLY for `P0` flows via `chrome-devtools` / Browser Subagent)*:
  - `0` console/hydration errors and `0` unexpected `4xx`/`5xx` network responses.
  - RTL/BiDi alignment verified (`dir="rtl"` + mixed English/code inputs).
  - Interactive touch targets `>= 44x44px` and `prefers-reduced-motion` respected.

---

## 4. Hard Pre-Commit Gate (`BLOCKED` Until `PASS`)

A `git commit` is **BLOCKED** until all of the following exit `0`:
- Active branch is NOT `main` or `master`.
- `git diff --cached --check` reports zero conflict markers or whitespace errors.
- Full verification command passes:
  - **Frontend**: `npm run check && npm test`
  - **Backend**: `vendor/bin/pint --test && vendor/bin/phpstan analyse --memory-limit=1G && php artisan test`

### Local Hook Enforcement
- **Frontend**: `.vite-hooks/pre-commit` (invoked automatically via `core.hooksPath = .vite-hooks/_`).
- **Backend**: `.githooks/pre-commit` (enable once per clone with `git config core.hooksPath .githooks`).

---

## 5. Milestone Release Tag Stop-Gate (Objective Major Change Rule)

Tags (`vMAJOR.MINOR.PATCH`) are created **strictly on clean, tested `main`** commits (never on feature branches) and **mirrored with the same version** across both repos when a change spans backend and frontend.

**STOP and ask the user for tag approval** on `main` when **either** objective trigger occurs:
1. **A full Epic is merged to `main`**.
2. **A breaking API contract change** lands on `main` (an endpoint removed or renamed, HTTP status or authorization policy narrowed, or a required request/response field changed in `public/api.json`).

> **Epic**: A parent Linear issue whose full set of child tracer-bullet tickets and `docs/specs/<slug>.md` acceptance criteria are merged to `main`.

Commands upon approval:
```sh
git checkout main && git pull --ff-only origin main
git tag -a vX.Y.Z -m "Release vX.Y.Z: <summary>"
git push origin vX.Y.Z
```

---

## 6. Problem -> Documentation -> `/retro` Loop

Whenever a bug, test failure, or integration mismatch is encountered:
1. Reproduce it with a failing test (`Red`).
2. Research the root cause and standard fix via `context7` / official docs.
3. Implement the minimal fix (`/ponytail`) and verify the full suite passes (`Green`).
4. Document the incident in `docs/INCIDENT_LOG.md`.
5. Run `/retro` at the end of the fix/session: convert mechanical errors into deterministic checks (tests, lint rules, hooks) and keep `AGENTS.md` lean.
