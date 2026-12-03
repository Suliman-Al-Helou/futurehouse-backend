# Feature Development Workflow (Living Document)

> **Mandatory for every new feature** across `frontend-course` and `backendCourse`.  
> Single source of truth for feature design, verification, and workflow evolution.
> **One Stage Per Message:** Execute only the currently requested stage and **STOP**, even if later stages are visible in the prompt.

---

## Pre-Flight: Session & Scope Gates

0a. **Baseline Check**: Start with `git fetch origin`, compare `pwd` against the folder the user named (if none named, ask before proceeding), run `git status -sb`, and verify target files exist on `origin/main` (`git ls-tree -r --name-only origin/main -- <target-paths>` or `git show origin/main:<file>`). If `rg` is not installed in the environment, use `grep -rn` as a fallback.
0b. **File-List Gate**: For **Track B** (bugfix / verification), list the expected files to touch now and wait for approval; for **Track A** (new feature), list expected files after `/to-spec` and wait for approval.
1. **Session-Start Branch Gate**: Ask whether to create a new branch `<type>/<SUL-XX>-<short-kebab-summary>` from `main` or stay on the current branch, stating your recommendation and reason.
   - **Pre-Commit Branch & History Stop-Gate**: Before any `git commit`, print the current branch name and wait for my confirmation. Never run `reset`, `branch -f`, `rebase`, or `force-push` without my explicit approval. Never use `--no-verify` to bypass a failing pre-commit hook without my explicit approval.
2. **Layer 0 — Risk Triage (`P0` / `P1` / `P2`)**: Classify blast radius before planning:
   - `P0`: Auth/Sessions, Role/BOLA/IDOR, Video Gating/HLS/YouTube security, Enrollments, Data Integrity.
   - `P1`: Student Learning Progress, Tasks/Exams, Instructor Portal, Notifications, Reviews.
   - `P2`: Static pages, SEO, cosmetic UI.
3. **Layer 1 — `/ponytail` Scope Minimizer**: Choose the smallest complete vertical slice that proves the behavior. Never cut trust-boundary validation, error handling preventing data loss, security, or accessibility.
   - **Scope Expansion Stop-Gate**: If work requires touching any file, config, or dependency outside the approved `0b` file list, **STOP**, announce the extra file(s) and reason, and wait for approval before editing.

---

## Standard 4-Step Feature Lifecycle

1. **Decision Check & Evidence-Backed Grilling (`/grill-with-docs`)**
   - Check existing `docs/adr/`, `decisions.md`, and `GLOSSARY.md` first so settled decisions are respected.
   - **Track A (`feat` / unsettled design)**: Run `/grill-with-docs` (`grilling` + `domain-modeling`). For each open decision on the frontier, verify current best practices via `context7` and official documentation before locking choices. Record new ADRs/glossary terms and defer out-of-scope ideas to `docs/FUTURE_FEATURES.md`.
   - **Track B (`fix` / verifying existing feature)**: Reproduce the bug or verify acceptance criteria via failing test (`Red`) first; escalate to Track A only if a design flaw is exposed.

2. **To-Spec (`/to-spec` — Track A only, after Grilling)**
   - Synthesize agreed decisions into a structured spec (`Problem Statement`, `Solution`, `User Stories`, `Implementation Decisions`, `Testing Decisions`, `Out of Scope`).
   - **Dual-Sync Constraint**: Check existing Linear issues first to avoid duplicates, then save the spec in **both** `docs/specs/<slug>.md` and **Linear** as a **Linear Document** (`save_document`) attached to the active Project (not as an issue, so `/to-tickets` creates issues cleanly without duplicating the spec).
   - Keep `Implementation Decisions` free of volatile file paths or raw code snippets unless encoding a state machine, schema, or contract shape.

3. **To-Tickets (`/to-tickets` — Track A only, after To-Spec)**
   - Break the spec into vertical tracer-bullet tickets with explicit blocking edges in **Linear** (and `docs/tickets/` when applicable). Log any out-of-scope follow-up items discovered during `/grill-with-docs` as `Backlog` issues in Linear in the same pass so they are never lost.

4. **TDD & Cross-Repo Delivery (`/tdd` + `api-contract-sync` + `/github-workflow-standard`)**
   - **Incident Check**: Read `docs/INCIDENT_LOG.md` for the target area before writing any fix.
   - **Red-Proof Gate (Edge-Cases-First TDD & Bug Fixes)**: Write failing boundary/reproduction tests (`Red`) before production code (`Green` -> `Refactor`), and **show both the test file content (or diff) and the failing test output** before editing production code. A failing (Red) test is not committed alone on a branch whose pre-commit hook runs tests; commit it together with its fix, or keep it untracked until then.
   - **Mutation Check**: Whenever a new test passes on its first run (e.g., pinning existing behavior), temporarily break the targeted production line (with explicit user approval), prove the test fails, revert immediately with `git checkout -- <file>`, and re-run to show it passes.
   - **Cross-Repo Ordering**: Merge/freeze backend contract (`FormRequest`, `API Resource`, `public/api.json`) first, regenerate frontend types (`npm run sync:types`), and pass `npm run check:contracts` before opening the frontend PR.
   - **Post-Feature Verification**: Follow `docs/TESTING_PROTOCOL.md` before any `git commit` or PR.
   - **Manual Verification Card (After Green, Before Commit)**: Backend-test-only changes may skip this card. For all other changes, before any `git commit`, output a card with: (a) prerequisites, including printing `DB_HOST` and refusing to proceed if it is not local; (b) numbered steps in plain language; (c) expected result per step; and (d) a cases table covering only the rows relevant to the change (from: `success`, `loading`, `server error`, `unauthorized`, `empty`, `double click`, `slow network`, `wrong id in URL`), with a one-line reason for each skipped row. Commit is **BLOCKED** until the user replies `"verified"` or lists failures.
   - **Dual-Sync Completion Gate**: a ticket is complete only when tests pass AND the Linear issue is Done AND `docs/specs/<ticket>.md` is `Status: Completed`.
   - **Full-Suite Pre-Push Gate**: before any `git push` run the full suite (`vp check && vp test` in frontend; `php artisan test` in backend), never a filtered subset. If parallel runs fail on the shared test DB, run without `--parallel`.
   - **Workflow Evolution**: at the end of each stage, propose one concrete improvement to this file; apply only after my approval.
