# Feature Development Workflow (Living Document)

> **Mandatory for every new feature** across `frontend-course` and `backendCourse`.  
> Single source of truth for feature design, verification, and workflow evolution.

---

## Pre-Flight: Session & Scope Gates

1. **Session-Start Branch Gate**: Inspect `git status -sb` in both repos at session start. Ask whether to create a new branch `<type>/<SUL-XX>-<short-kebab-summary>` from `main` or stay on the current branch, stating your recommendation and reason.
2. **Layer 0 — Risk Triage (`P0` / `P1` / `P2`)**: Classify blast radius before planning:
   - `P0`: Auth, Role/BOLA boundaries, Video Gating/Security, Enrollment, Data Integrity.
   - `P1`: Core Student Learning & Instructor Portal flows.
   - `P2`: UI polish, SEO, static content.
3. **Layer 1 — `/ponytail` Scope Minimizer**: Choose the smallest complete vertical slice that proves the behavior. Never cut trust-boundary validation, error handling preventing data loss, security, or accessibility.

---

## Standard 4-Step Feature Lifecycle

1. **Decision Check & Evidence-Backed Grilling (`/grill-with-docs`)**
   - Check existing `docs/adr/`, `decisions.md`, and `GLOSSARY.md` first so settled decisions are respected.
   - **Track A (`feat` / unsettled design)**: Run `/grill-with-docs` (`grilling` + `domain-modeling`). For each open decision on the frontier, verify current best practices via `context7` and official documentation before locking choices. Record new ADRs/glossary terms and defer out-of-scope ideas to `docs/FUTURE_FEATURES.md`.
   - **Track B (`fix` / verifying existing feature)**: Reproduce the bug or verify acceptance criteria via failing test (`Red`) first; escalate to Track A only if a design flaw is exposed.

2. **To-Spec (`/to-spec` — Track A only, after Grilling)**
   - Synthesize agreed decisions into a structured spec (`Problem Statement`, `Solution`, `User Stories`, `Implementation Decisions`, `Testing Decisions`, `Out of Scope`).
   - **Dual-Sync Constraint**: Check existing Linear issues first to avoid duplicates, then save the spec in **both** `docs/specs/<slug>.md` and **Linear** (`@[plugin:linear]`).
   - Keep `Implementation Decisions` free of volatile file paths or raw code snippets unless encoding a state machine, schema, or contract shape.

3. **To-Tickets (`/to-tickets` — Track A only, after To-Spec)**
   - Break the spec into vertical tracer-bullet tickets with explicit blocking edges in **Linear** (and `docs/tickets/` when applicable).

4. **TDD & Cross-Repo Delivery (`/tdd` + `api-contract-sync` + `/github-workflow-standard`)**
   - **Edge-Cases-First TDD**: Write failing boundary tests (`Red`) for auth isolation, threshold boundaries, and race/flush conditions before production code (`Green` -> `Refactor`).
   - **Root-Cause Reproduction Test**: For bug fixes, add a failing test at the exact boundary before editing production code.
   - **Cross-Repo Ordering**: Merge/freeze backend contract (`FormRequest`, `API Resource`, `public/api.json`) first, regenerate frontend types (`npm run sync:types`), and pass `npm run check:contracts` before opening the frontend PR.
   - **Post-Feature Verification**: Follow `docs/TESTING_PROTOCOL.md` before any `git commit` or PR.
