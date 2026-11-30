# Authentication & Authorization Glossary

Canonical domain terminology and architectural concepts governing identity verification, token lifecycles, and authorization layers across the backend platform.

## Authentication Terms

**Sanctum Token**:
A cryptographically secure, hashed bearer token issued via Laravel Sanctum to authenticate API consumers without server-side session state.
_Avoid_: API Key, Session Cookie, JWT

**Token Bloat**:
The uncontrolled accumulation of obsolete or abandoned authentication tokens within the persistence store due to issuing credentials without pruning.
_Avoid_: Memory leak, Token overflow, Session clutter

**Single Session Policy**:
An authentication lifecycle rule that purges all existing active tokens for a user before issuing a new token upon successful authentication.
_Avoid_: Session concurrency, Multi-login, Sticky session

**Dual-Tier Throttling**:
A compound rate-limiting strategy that restricts incoming requests concurrently by a specific identity credential and by origin IP address.
_Avoid_: Simple throttling, IP-only rate limit

## Authorization Terms

**RBAC (Role-Based Access Control)**:
An access management model where operational privileges and system capabilities are assigned strictly based on defined user roles rather than individual user identities.
_Avoid_: User-level permissions, Ad-hoc privilege assignment

**Role Enum**:
A strictly-typed PHP backed enumeration (`UserRole`) that defines all valid user classifications and prevents invalid role states in the domain model. In the pure Spatie architecture, enum cases map directly to Spatie role names (`roles.name`).
_Avoid_: Hardcoded role strings, Magic strings, Role constants

**Resource Policy**:
A domain authorization class (`UserPolicy`) encapsulating entity-level permission rules and resource ownership boundaries before permitting state changes.
_Avoid_: Controller permission checks, In-method role assertions, Hardcoded role checking

**HTTP Middleware Gate**:
A request boundary interceptor (`RoleMiddleware`, `AdminMiddleware`) that validates role prerequisites at the HTTP routing layer prior to controller execution.
_Avoid_: Inline route gates, Manual request guards

**Permission**:
A granular, atomic operational privilege (e.g., `'courses.create'`, `'users.view'`) assigned to roles via Spatie Laravel Permission, governing specific actions within the system independently of high-level user classifications.
_Avoid_: User-level hardcoded flags, Ad-hoc boolean column permissions, Role-only checks

**Super Admin Bypass**:
A centralized pre-authorization hook (`Gate::before`) that evaluates authenticated identity privileges before any individual policy method executes, granting administrative users universal access across all abilities while returning `null` for non-administrators to cascade to standard policy evaluations.
_Avoid_: Repetitive policy `before()` hooks, In-controller admin if-checks, Blanket authorization disabling

**Perimeter Gate vs Entity Policy**:
The architectural separation of concerns between HTTP routing boundaries and domain data integrity: Perimeter Gates (Middleware such as `RoleMiddleware`, `AdminMiddleware`, `auth:sanctum`) evaluate coarse request-level access before controller dispatch, whereas Entity Policies (`UserPolicy`, `CoursePolicy`, `LessonPolicy`) enforce fine-grained, state-dependent resource ownership rules on specific Eloquent models.
_Avoid_: Checking resource ownership in middleware, In-controller role validation, Blurring route gates with data policies

## BFF & Frontend Integration Terms

**BFF Token Isolation**:
An architectural pattern where upstream backend bearer tokens (Sanctum) are securely trapped and encrypted within the server-side Next.js BFF layer (`iron-session`), exposing only sanitized identity state and opaque HttpOnly cookies to client runtimes.
_Avoid_: LocalStorage token storage, Client-side Bearer header injection

**Hydration Gate**:
A server-side route boundary enforcement pattern (Server Component Layout) that validates authentication and role claims before streaming HTML markup to the client, preventing visual flicker (flash of unauthenticated content) during page loads.
_Avoid_: Client-only auth checks, UseEffect route guards, FOUC-inducing redirects

**Edge Session Guard**:
A deterministic session invalidation mechanism implemented in proxy handlers that captures upstream `401 Unauthorized` responses and synchronizes state by immediately dispatching expired cookie invalidation headers (`Set-Cookie: max-age=0`) to the browser.
_Avoid_: Stale client cookies, Asynchronous zombie sessions, Silent proxy passthrough

**Session Resealing**:
The automatic decryption, mutation, and re-encryption of HttpOnly session cookies during in-flight state mutations (such as user profile updates) without forcing user re-authentication.
_Avoid_: Stale session cache, Manual re-login, Client cookie editing

**Role-Based Post-Login Dispatcher**:
A deterministic navigation handler that evaluates authenticated identity claims to direct users to their privileged root interface (`/admin` vs `/dashboard`) while respecting sanitized redirection intents.
_Avoid_: Hardcoded dashboard redirect, Blind route dispatching

## Video & Live Sessions Domain Terms

**Video Asset**:
A first-class persistence entity representing an external or hosted video linked to a course curriculum or an archived live meeting.
_Avoid_: Video link, Meeting attachment, Media URL.

**Provider Video ID**:
The canonical, stripped, unique identifier issued by the video hosting provider (e.g., 11-character alphanumeric YouTube token), sanitized to exclude protocol, query parameters, tracking tags, and timestamps.
_Avoid_: Full YouTube URL, Embed string.

**Meeting Recording Replay**:
A specialized `VideoAsset` categorized with `type: recording` and bound to a completed `ZoomMeeting` record, providing asynchronous playback for students.
_Avoid_: Zoom archive, Lesson duplicate.



## Engagement & Drop-off Detection Domain Terms

**Enrollment Engagement Status**:
A mutually exclusive classification of a student's current activity state within a specific course enrollment, derived from completion percentage and time elapsed since the last recorded interaction:
- **Completed (`مكتمل`)**: The student has finished 100% of currently available lessons in the course; excluded from inactivity alerts.
- **Not Started (`لم يبدأ`)**: Enrolled for `<= 3` days and has not opened the first lesson.
- **Active (`نشط`)**: Last recorded course interaction occurred `< 3` days ago.
- **At Risk (`شبه خامل`)**: No recorded course interaction for `3–7` days (or `> 3` days since enrollment/new lesson addition without opening it).
- **Stalled (`خامل / متوقف`)**: No recorded course interaction for `> 7` days.
_Avoid_: Overlapping status labels (e.g., "متأخر" as a separate state), global user-level inactivity (must be per-enrollment).

**Drop-off Point**:
The specific lesson (or task) where a `Stalled` or `At Risk` student stopped progressing, which—due to sequential lesson unlocking—is always the first incomplete lesson in the curriculum.
_Avoid_: Last-opened arbitrary lesson.
