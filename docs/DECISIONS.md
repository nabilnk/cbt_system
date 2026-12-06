# Architecture Decision Records

## ADR-001 - Application Architecture

Status: Accepted

Use Laravel Modular Monolith architecture.
Prepare the database and authorization layer
for future multi-school support.

## ADR-002 - Technology Stack

Status: Accepted

- Laravel 12
- MySQL
- Blade
- Tailwind CSS
- Alpine.js
- JavaScript
- Vite
- PHPUnit

## ADR-003 - User Roles

Status: Accepted

- Admin
- Teacher / Supervisor
- Student

Teacher permissions depend on assignments.

## ADR-004 - Time Management

Status: Accepted

Store application timestamps consistently in UTC.
Display local time using the school timezone.

The server is authoritative for examination deadlines.

## ADR-005 - Scoring Architecture

Status: Accepted

Separate answer evaluation from scoring strategies.

Regular scoring and response-based scoring
must be independently maintained.

The exact VN/IRT algorithm remains pending validation.

## ADR-006 - Versioning

Status: Accepted

Published examination content and question versions
must remain consistent throughout execution and scoring.

## ADR-007 - Infrastructure

Status: Accepted

Start with database-backed sessions, cache and queue.

Introduce Redis and WebSocket infrastructure
when justified by functional or performance requirements.

## ADR-008 - Identity Architecture

Status: Accepted

Use a centralized users table for all application roles.

Each account belongs to one school in V1.

Staff accounts use email.
Student accounts use NISN.

Student email is optional.
NISN must be unique within its school.
Staff email remains globally unique in V1.

Academic profiles and teacher assignments
will be implemented separately.

## ADR-009 - Authorization Foundation

Status: Accepted

Use PHP backed enums for application roles.

Use middleware for role and account status checks.

Use policies for resource-level authorization.

Use school-scoped queries for tenant-owned records.

Tenant isolation must be tested for every
new business module.

## ADR-010 - Initial Account Provisioning

Status: Accepted

Create the initial school and administrator
using the cbt:setup-school Artisan command.

Never store production credentials
in seeders or committed source code.

Use a database transaction for provisioning.

## ADR-015 - Application Layout Architecture

Status: Accepted

Use a shared application base layout.

Use a separate staff layout for administrators
and teachers.

Use a student layout without administrative navigation.

Examination fullscreen pages will use a dedicated
exam layout.

## ADR-016 - Role-Based Navigation

Status: Accepted

Centralize staff navigation in config/navigation.php.

Filter visible menu items by user role.

Disable menu items when their routes are unavailable.

Backend middleware and policies remain authoritative
for access control.

## ADR-017 - Design System

Status: Accepted

Use reusable anonymous Blade components.

Maintain application layout styles separately
from authentication styles.

Use local SVG icons without external CDN dependencies.

Use Alpine.js for theme, sidebar and dropdown states.

Persist only non-sensitive UI preferences
in localStorage.

## ADR-018 - School Context Enforcement

Status: Accepted

All protected application routes must validate
the configured school context.

Authentication alone is not sufficient to authorize
access to school-owned resources.

A mismatched school context invalidates
the current authenticated session.

## ADR-019 - Inactive Account Enforcement

Status: Accepted

Inactive users and users from inactive schools
must be denied access.

Both HTML and JSON protected requests must
invalidate the session when account access is revoked.

## ADR-020 - Database Testing Strategy

Status: Accepted

Use SQLite in-memory for fast automated tests.

Use a dedicated local MySQL database for
database compatibility and integration testing.

Testing database:
db_cbt_system_testing

Testing database account:
cbt_test

Never run automated database refresh operations
against development or production databases.

Enforce database safety checks in the base TestCase.

## ADR-021 - Session Security

Status: Accepted

Use database-backed sessions for the application.

Use HttpOnly session cookies.

Use SameSite Lax as the initial cookie policy.

Enable secure cookies when deploying through HTTPS.

Examination session behavior will be refined
during Exam Engine development.

## ADR-022 - Dynamic School Branding

Status: Accepted

Store the school application name and logo path
in the schools table.

Serve branding images through a controlled endpoint
using the configured school context.

Store uploaded logos on the local filesystem disk.
Accept only validated PNG, JPEG and WebP images.

## ADR-023 - License Ownership

Status: Accepted

Store school licensing separately in school_licenses.

School administrators may view but cannot modify licenses.

V1 license provisioning and renewal use the cbt:license
Artisan command.

Future versions may introduce a dedicated operator portal.

## ADR-024 - License and Student Capacity Rules

Status: Accepted

License expiration is inclusive of the expiration date
in the school timezone.

An unconfigured license is not active.

Student capacity counts all student accounts
within the school, including inactive accounts.

License updates and future student creation must
coordinate using a school row lock.

Student capacity enforcement will be integrated
in Batch 2.5.

License enforcement for starting new examinations
will be integrated in the Exam Engine.

Do not interrupt existing examinations solely
because a license expires during execution.

## ADR-025 - Academic Calendar Architecture

Status: Accepted

Store academic years and semesters as separate
school-owned database entities.

Generate the academic year label from its dates.

A semester must belong to the same school
as its academic year.

Semester dates must remain within the academic year.

Academic year and semester periods cannot overlap
within their respective scopes.

## ADR-026 - Academic Period Activation

Status: Accepted

Allow at most one active academic year per school.

Allow at most one active semester per school.

An active semester must belong to the active year.

Switching academic years clears the previous
active semester.

Activation is an explicit administrative action.

Use database transactions and school row locking
to coordinate academic calendar mutations.

All academic calendar mutations must use
AcademicCalendarService.

## ADR-027 - Academic Period Data Lifecycle

Status: Accepted

Active academic periods cannot be deleted.

Academic years with existing semesters
cannot be deleted.

Historical academic periods must be preserved
when referenced by future business modules.

Future modules must enforce restrictions
on editing or deleting referenced periods.

## ADR-028 - Subject Master Data

Status: Accepted

Subjects belong directly to schools and are reusable
across academic years.

Subject codes must be unique within each school.

Normalize subject codes to uppercase.

Use stable subject IDs for future teacher assignments,
question banks and examinations.

## ADR-029 - Academic Class Architecture

Status: Accepted

Classes belong to schools and academic years.

A class is identified by its academic year,
grade and group name.

Support grades 1 through 12.

Class names are normalized to uppercase.

Class records cannot be transferred between academic
years through the administrative update workflow.

Student enrollment history will reference class records
rather than overwriting historical class ownership.

## ADR-030 - Master Data Lifecycle

Status: Accepted

Active subjects and classes cannot be deleted.

Inactive records remain stored until explicitly deleted.

Academic years with existing classes cannot be deleted.

All master catalog mutations must use
MasterCatalogService.

Future teacher assignments, student enrollments
and examinations must protect referenced master data
through database constraints and business validation.

Teacher access will be restricted according to
assignments introduced in Batch 2.4.

## ADR-031 - Teacher Account Management

Status: Accepted

Teacher accounts use the existing users table
with the teacher role.

Administrators manage teacher accounts within
their own school.

Staff email addresses remain globally unique.

Teacher passwords are hashed before persistence.

Password resets, email changes and account
deactivation rotate remember tokens and revoke
stored database sessions.

Teacher accounts are deactivated rather than
permanently deleted through the administrative UI.

## ADR-032 - Teacher Assignment Architecture

Status: Accepted

Teaching assignments reference a teacher, subject,
academic year, semester and class.

Composite foreign keys protect school ownership
and academic year consistency.

Duplicate assignment combinations are prohibited.

Team teaching is supported.

Assignment history is preserved using active
and inactive statuses.

## ADR-033 - Assignment-Based Authorization

Status: Accepted

Effective teaching assignments require an active
school, teacher, assignment, subject, class,
academic year and semester.

Teacher resource authorization must validate
the exact relevant assignment combination.

Teacher access must not be granted merely
because the user has the teacher role.

Exam supervision assignments will be managed
separately by the examination session module.

## ADR-034 - Referenced Master Data Protection

Status: Accepted

Subjects, classes and semesters with existing
teacher assignments cannot be deleted.

Inactive assignments remain historical references.

All teacher and assignment mutations must
coordinate using school row locking.

Session revocation must be revisited if the
application changes its session storage driver.

## ADR-035 - Student Account Management

Status: Accepted

Student accounts use the existing users table
and student authentication portal.

NISN is stored as a string to preserve leading zeros.

Student accounts are deactivated rather than
permanently deleted through the administrative UI.

Password resets and identity changes revoke stored
database sessions where applicable.

## ADR-036 - Student Enrollment History

Status: Accepted

Store class placements as separate enrollment records.

Allow one current enrollment per student
within an academic year.

Class transfers close the previous enrollment
and create a new enrollment.

Academic year changes preserve previous placements.

## ADR-037 - Student License Enforcement

Status: Accepted

Count all student accounts, including inactive accounts,
against the school license quota.

Require an active license when creating student accounts.

Coordinate student creation and license updates
using school row locking.

Existing student management does not consume new quota.

## ADR-038 - Student Excel Import

Status: Accepted

Use PhpSpreadsheet for XLSX import and export.

Limit synchronous imports to 50 students and 2 MB.

Separate preview and commit operations.

Bind encrypted preview data to the school,
administrator and browser session.

Expire preview data after 15 minutes.

Revalidate license, quota, NISN and class references
during the commit transaction.

Import all valid rows atomically or roll back the batch.

Prevent successful import replay using a unique token.

## ADR-039 - Initial Student Credentials

Status: Accepted

Generate a separate random password for every
imported student.

Persist only password hashes.

Return initial credentials in an XLSX response.

Do not retain a downloadable plaintext credential copy.

Lost initial credentials require an administrative reset.

## ADR-040 - Teacher Student Roster Authorization

Status: Accepted

Teachers may view active students currently enrolled
in effectively assigned classes.

Teachers cannot create or modify student accounts
through the teacher portal.

Historical examination access will be governed
by future examination-specific authorization.

## ADR-041 - Private Response Caching

Status: Accepted

Authenticated portal responses must include
private and no-store cache-control directives.

Authentication and authorization remain
the primary access control mechanisms.

## ADR-042 - Import Commit Authorization

Status: Accepted

Student import previews are bound to a school,
administrator and browser session.

Administrator eligibility is checked again
inside the import transaction.

Successful import identifiers must remain unique
even if a stale preview cache entry exists.

Oversized spreadsheet cell content must be
rejected during preview.

## ADR-043 - Master Data Concurrency

Status: Accepted

Coordinate master data mutations using
database transactions and school row locking.

Student quota checks and student account creation
must occur within the same transaction.

Verify quota enforcement with independent
MySQL worker processes in an isolated testing database.

Concurrency smoke testing does not replace
production-scale load testing.

## ADR-044 - Unified Question Bank Architecture

Status: Accepted

Use a unified question identity and version model
for all six supported question types.

Supported types:
- Single choice
- Multiple choice
- Categorical choice
- Matching
- Short answer
- Essay

Question type and subject are stable identity fields.

## ADR-045 - Question Versioning

Status: Accepted

Separate question identity from question content.

Draft versions may be edited through validated
application services.

Published versions must remain unchanged.

Future exam packages must reference explicit
published question version IDs.

Batch 3.1 establishes draft creation and metadata
editing only.

Publication and revision workflows require
complete question validation.

## ADR-046 - Question Bank Authorization

Status: Accepted

Administrators manage questions within their school.

Teachers may manage their own questions only
when the corresponding subject is effectively assigned.

Question ownership is independent of academic year.

Exam authorization must separately validate
the exact relevant subject, class and semester.

Teacher-to-teacher question sharing is deferred.

## ADR-047 - Question Response and Scoring Separation

Status: Accepted

Separate response structure from scoring configuration.

Use stable option keys within each question version.

Do not expose private scoring configuration
through ordinary model serialization.

Future student-facing responses must use
explicitly whitelisted response fields.

Do not determine statistical item difficulty
from manually selected difficulty labels.

The final VN/IRT method and score scale
remain pending client confirmation.

## ADR-048 - Shared Stimulus Architecture

Status: Accepted

Support shared stimuli within the same
school and subject.

Preserve stimulus snapshots referenced
by published question versions.

Question and stimulus media management
will be introduced in Batch 3.4.

## ADR-049 - Objective Question Editor

Status: Accepted

Use one objective question service for single choice,
multiple choice, categorical and matching questions.

Validate content based on the question identity type.

Generate option keys server-side.

Replace draft options inside a database transaction.

Do not modify published question versions.

## ADR-050 - Objective Answer Credit

Status: Accepted

Evaluate objective answers through ObjectiveCreditService.

All or Nothing:
Return 1 only for a fully correct answer.

Proportional:
For multiple choice, calculate the difference between
the true-positive and false-positive proportions.

Clamp the result to the range 0 through 1.

For categorical and matching questions,
divide correctly mapped items by the total item count.

Half Credit:
Return 1 for fully correct answers.
Return 0.5 for incomplete answers with a proportional
credit of at least 0.5.
Otherwise return 0.

Reject malformed answer structures and invalid option keys.

Objective answer credit is separate from final exam scoring.

The VN/IRT algorithm remains pending client confirmation.

## ADR-051 - Objective Editor Version Protection

Status: Accepted

Require the expected question version ID for
objective question mutations.

Reject mutations against published versions
and outdated version IDs.

Same-version concurrent editing remains
a known limitation.

## ADR-052 - Client-Facing Interface Content

Status: Accepted

Keep client-facing interface content concise,
professional and relevant to user tasks.

Do not display development phase names,
batch numbers, internal implementation notes,
or development roadmap placeholders.

Maintain technical explanations in developer documentation.

Provide scoring instructions only when relevant
to the teacher's configuration choices.

## ADR-053 - Written Question Architecture
Status: Accepted
Reuse question identity/version, school scope and transactions.
Store written configuration in existing JSON fields; no option records.
Preserve the objective implementation.

## ADR-054 - Short Answer Evaluation
Status: Accepted
Support 1-10 alternatives, configurable credit, case sensitivity and
whitespace normalization. Require full-credit alternative, reject duplicates.
Exact normalized matching; no fuzzy/AI evaluation.

## ADR-055 - Essay Rubric Evaluation
Status: Accepted
Use explicit guidance and weighted criteria. Return null before grading.
Validate every awarded criterion point and normalize by maximum total.
Grading authorization, persistence and audit history are deferred.

## ADR-056 - Unified Question Credit Evaluation
Status: Accepted
Delegate six-type evaluation to existing ObjectiveCreditService and new
WrittenCreditService through QuestionCreditService.
Final exam scoring and VN/IRT method and scale remain pending.

## ADR-057 - Limited Rich Question Markup
Status: Accepted

Use a restricted authoring syntax with a toolbar and saved-content preview.
Do not accept executable HTML, external image URLs, scripts or iframes.
Escape every authored text fragment and use fixed renderer-generated HTML.
Bundle KaTeX locally; disable trust and bound expansion/size.
The rich editor is not a full WYSIWYG editor.

## ADR-058 - Private Question Media
Status: Accepted

Use a dedicated private disk and generated immutable paths.
Accept only actual PNG/JPEG input with size and dimension limits; re-encode with GD.
Authorize downloads through question ownership, school, effective assignment and stimulus reference.
Do not expose files through public storage links.
No deletion workflow until historical references can be accounted for.
Disk writes and database commits are not a single atomic transaction; compensate on error.

## ADR-059 - Rich Content Synchronization
Status: Accepted

Preserve existing scoring and response configuration schemas.
Store rich markup with a plain-text projection on question versions.
Prune changed-field markup inside the existing draft transaction.
Check field fingerprints before rich-editor writes.
Preserve unchanged formats on basic-editor saves and normalize line endings.
Same-version conflicts in basic editors and stimulus selection remain a limitation.

## ADR-060 - Immutable Shared Stimulus Snapshots
Status: Accepted

Create a new stimulus snapshot for changed content.
Share only within the same school and subject.
Teachers select their own stimuli or keep the attached snapshot.
Administrators may attach any stimulus in the same school and subject.
Future exam packages reference explicit published versions and preserve their stimulus/media snapshots.

## ADR-061 - Structured Excel and Word Question Import
Status: Accepted
Both formats use a three-column question/field/value template.
One active authorized subject per file. All six question types.
Native OOXML subset only; do not execute formulas, extract ZIP paths,
resolve external relationships or accept macro/embedded objects.
Use existing content validators and explicit text cells for templates.
Rich markup is limited to the Batch 3.4 grammar. Native Office layout
is not reproduced; unsupported structures are rejected.

## ADR-062 - Import Preview and Atomic Commit
Status: Accepted
Validate without persistent question/media writes. Store a bounded,
encrypted preview for 15 minutes, bound to tenant, actor, role and session.
Recheck permissions and content during commit under school lock.
Insert all drafts, stimuli, media metadata and receipts in one DB transaction.
Track disk writes and compensate on rollback if no committed reference exists.
Unique receipt token prevents replay even with stale cache. No outer
transaction retry for filesystem side effects. Crash orphan reconciliation
remains future work. Re-upload with new token may create duplicates.

## ADR-063 - Import Image and Stimulus Handling
Status: Accepted
Accept embedded PNG/JPEG from supported Word inline drawings and Excel
cell-anchored pictures. Reuse GD encoder and private storage authorization.
Never accept database image IDs from documents. Bind images to the new
question and share immutable stimulus snapshots within a file by local key.
Text/image order is represented by rich markup with appended image blocks.
No automatic native formatting or equation conversion in this version.

## ADR-064 - Question Publication Lifecycle
Status: Accepted
Validate editor contracts, credit configuration, rich projection, stimulus scope and referenced files before publishing.
Published versions are immutable through application mutation services. Revisions copy the latest published version.
A new draft does not invalidate previously published versions. Exams must pin an explicit published version ID.

## ADR-065 - Draft Optimistic Concurrency
Status: Accepted
Require version ID plus draft revision on every staff HTTP mutation.
Check the token inside the school-locked transaction and advance revision after successful writes.
Reject stale edits with HTTP 409. Internal imports remain trusted transactional service calls.
Legacy feature fixtures receive fresh tokens through a test-only adapter; dedicated integration tests enforce missing/stale token behavior.

## ADR-066 - Historical Media Authorization
Status: Accepted
Historical media delivery requires access to the question and version-specific reference checks.
Reuse immutable media and stimulus references when copying a version. Do not duplicate or delete image files during revision.
Student-facing payload and media access must be separately designed for an authorized exam attempt.

## ADR-067 - Exam Period Calendar and Identity
Status: Accepted
Tie exam periods to a school, academic year and semester using composite foreign keys. Allow overlapping periods, enforce unique normalized period code, lock period dates after package creation, archive empty periods only.

## ADR-068 - Versioned Exam Package Foundation
Status: Accepted
Separate immutable exam package identity from versioned metadata. Create draft V1 transactionally. Keep future exam versions and question version references explicit. Defer publication until full configuration is validated.

## ADR-069 - Exam Mutation Authorization and Concurrency
Status: Accepted
Admin-only exam foundation. Reuse school-wide lock and fresh actor authorization. Validate revision counter for period writes and version/revision pair for package writes. Keep teacher access scoped to later class/session assignment design.
\
## ADR-070 - Versioned Exam Configuration and Class Targets
Status: Accepted
Store validated exam configuration on the draft version and class targets in a tenant-bound pivot. No enrollment until session setup. Preserve shared optimistic revision and transactional authorization.

## ADR-071 - Timer, Navigation and Security Configuration
Status: Accepted
Separate submission mode from navigation mode and multi-exam order. Store fixed fullscreen/device policy and configurable tolerance; enforce only through server-authoritative attempt lifecycle in later phases.

## ADR-072 - Scoring Mode Separation
Status: Accepted
Support regular equal/type/item weights. Response-based mode stores intent only; no manual difficulty weights or unvalidated VN/IRT formula. Require validated final method before production scoring.

## ADR-073 - Pin Published Question Versions
Status: Accepted
Use explicit published question_version IDs in each exam version. Do not
follow latest draft or overwrite historical assignments automatically.

## ADR-074 - Transactional Exam Composition
Status: Accepted
Validate and replace the complete ordered assignment list under the shared
exam draft revision guard and school transaction lock. Catalog/random selection
are read-only. Enforce school and subject scope plus one version per question.

## ADR-075 - Relative Individual Weights and Composition Warnings
Status: Accepted
Retain positive integer relative weights, used only for regular per-question
scoring. Do not require their sum to equal 100. Allow incomplete draft composition
and warn for type-weight mismatches; enforce final consistency at publication.
Do not implement statistical scoring or attempt randomization at this stage.

## ADR-076 - Mandatory Unscored Practice
Status: Accepted
Practice has its own duration and published question assignments per exam version.
No practice score affects the main exam. Configuration required before future publication.
The engine will enforce completion before main attempt; it is not implemented here.

## ADR-077 - Practice/Main Identity Separation
Status: Accepted
Disallow overlap by question identity within one exam version in both assignment
write paths under the existing school lock. Reuse catalog and frontend selection.
Historical versions remain pinned; separate identities can still contain similar text.

## ADR-078 - Shared Revision Guard for Practice
Status: Accepted
Practice updates use the same transactional version_id and draft_revision checks
as metadata, configuration and main assignments. Store configuration and rows atomically.

## ADR-079 - Planned Multi-Exam Sessions

Use an ordered set of exact package version references with planned revisions and duration snapshots. A draft plan never grants admission. Require explicit revalidation when packages change and before scheduling.

## ADR-080 - Participant and Supervisor Enrollment

Store a roster snapshot from active current enrollments in selected classes, optionally a selected subset. Require common class eligibility across packages and active same-school teacher supervision. Reject overlapping participants/supervisors and repeated package enrollment for the same student in the period. Cancellation retains history and releases conflicts.

## ADR-081 - Session Timing and Token Security

Freeze school timezone per session, persist UTC window, include mandatory practice in allocation. Generate token server-side, store hash and bounded validity, show plaintext only at issuance, invalidate on draft mutation/cancellation. Token admission and automatic rotation remain future work. Use school lock and session revision guard for all changes.

## ADR-082 — Immutable Exam Publication and Revision
Publish only complete exam versions. Reuse question publication validator and canonical stored configuration validation. Increment revision on publish; copy rows by explicit allowlist for revisions. Preserve pinned versions and historical reads.

## ADR-083 — Explicit Session Scheduling Gate
Plan on drafts, schedule only published exact versions. Recompute and compare roster/duration, check conflicts, period, eligibility and current revision under school lock. Freeze scheduled sessions; cancel before start only. Clear planning token at transition.

## ADR-084 — License and Token Boundaries
Require license through scheduled end date and scheduled token issuance; allow preparation and historical reads. No quota mutation. Runtime admission and ongoing attempt handling belong to Phase 5; no abrupt termination. Manual rotation retained. No student admission routes in Phase 4.

## ADR-085 — Separate Session Admission from Attempt
A student must be an explicit enrolled participant of a scheduled session. Admission is a grant, not a start. Enforce UTC; validate runtime readiness and remaining session duration; do not use client clocks. Preserve exact published package references.

## ADR-086 — Browser Session Binding and Token Continuity
Use a unique session/student admission bound to HMAC of Laravel session ID, under school lock. Verify token hash/window for new grants only, throttle per actor, no raw token/cookie storage or old input. Same-session refresh/retry remains authorized after rotation; other browser/session denied. Audited recovery/transfer is required before attempt starts. Browser UA is only a compatibility heuristic, not hardware identity. No unauthorized reset endpoint.

## ADR-087 — Attempt Identity and Sequential Preparation
Pin exact session version and planned revision; unique per student/exam/session, backend decides first unfinished. No client selection or arbitrary status changes. Prepared is not started; no deadline yet. Require revalidated bound grant in transaction and enough remaining time.

## ADR-088 — Audited Pre-Attempt Browser Recovery
Request from authenticated target browser, 10-minute bounded ticket, max five live requests and throttled endpoint. Explicit same-school admin or assigned active supervisor decision; verify identity/reference, reason and confirmation; compare old binding, atomically transfer existing grant, supersede others. Preserve attempt and admission time, no token or cookie in response. Active attempt transfer is intentionally blocked until continuation policy, timers and answer recovery are implemented.

## Practice engine decisions
- Server-owned immutable UTC deadline; no pause/reset on refresh or approved recovery.
- Isolated unscored practice; explicit per-item save with global practice revision. No practice data in scoring cohorts.
- practice_completed is non-terminal for main exam. No main start until main UI and gate exist.
- Effective timeout enforced on every content/answer/media request; browser submits completion opportunistically, server finalizer deferred. Recovery is permitted for consistent practice state without extending schedule.
- Same school-level transaction lock for correctness; benchmark contention before production.

## Batch 5.3 — Practice Engine
- [ ] 25 PracticeEngineTest SQLite / MySQL
- [ ] 530 full regression SQLite / MySQL
- [ ] Syntax, route, Blade and Vite
- [ ] Manual practice: six question types, rich media, deadline, stale tab, offline, browser transfer, manual/timeout finish
- [ ] Pending manual QA: 3.6, 4.1–4.6, 5.1–5.2 (and 5.3 if skipped).

## Batch 5.3 — Practice Engine
- [ ] 25 PracticeEngineTest SQLite / MySQL
- [ ] 530 full regression SQLite / MySQL
- [ ] Syntax, route, Blade and Vite
- [ ] Manual practice: six question types, rich media, deadline, stale tab, offline, browser transfer, manual/timeout finish
- [ ] Pending manual QA: 3.6, 4.1–4.6, 5.1–5.2 (and 5.3 if skipped).

## Main engine decisions
- Separate authoritative main deadline, exclusive end. Use Carbon copy for calculations; never mutate captured start time.
- Snapshot order once transactionally per attempt, preserve stable option identity; random permutations need not differ between participants.
- Manual answer save + global revision and one-way sequential navigation as foundation; autosave, idempotency keys, offline retry, review flags and richer position recovery deferred to 5.5.
- Reuse existing rich renderer and browser recovery, with phase-specific authorized media. No scoring or exposure of correct answers.
- Main timeout blocks content/writes but is not submission; finalizer and progression later. Active eligibility rechecks and coarse school lock require production policy/load review.

## Main autosave decisions
- Keep Batch 5.4 manual save route; add main.sync JSON for backwards compatibility. One global revision across both routes.
- Retry immutable request ID/body, HMAC payload fingerprint, committed receipt; replays never overwrite later revisions, current_revision distinguishes stale acknowledgement. Authorization and deadline before replay.
- Debounce 600ms; one in-flight per page; 12s fetch timeout and 1–15s exponential backoff. Unknown results retry; definitive conflict blocks until explicit reload. No localStorage/sessionStorage answer persistence.
- Save answer + review flag + destination atomically before navigation. Sequential flag cannot reopen prior question. GET remains read-only. Confirmed state survives recovery; unconfirmed RAM drafts can be lost when page closes. No extra time.
- Existing school lock and snapshot verification maintained; load test and receipt retention needed before production. No final submit/auto-submit or violation policy yet.

## Batch 5.6 security decisions
- N allowed, N+1 blocks; per-unblock cycle resets, historical total retained; epoch invalidates delayed reports; main_revision increments on block/unblock.
- Client incident latch, 300ms navigation grace, server receipt-time 3s dedup, report UUID, 60/min rate limit, report timeout 8s/retry 2s. Offline alone never counted.
- Fullscreen UI only, not attestation; physical-device identity not guaranteed. No JS/persistent answer storage changes. Same school lock for all mutations. Staff review before unblock, no time extension. Full page navigation may require reentry. Monitor and test browser limitations and load.

## Batch 5.7 submission decisions

Use exact attempt identity for idempotent terminal acknowledgement, current revision for early manual submit, deadline precedence and server-only finalization. Scheduler runs every minute with a ten-minute overlap lock; due row writes use school lock and one transaction per attempt. Browser timeout requests are optional and explicit; server rejects early timeout. No fabricated completion for never-started exams. Preserve historical block/counters and all confirmed responses. On lost submit ACK, freeze edits and consult server progress. Worker activation and monitoring are deployment requirements.

## Batch 5.8 integration decisions

Continue the same genuinely started attempt despite mutable eligibility drift, including main after completed practice; do not waive active-account, school, binding, roster snapshot, scheduled version, deadline, security or sequencing. New admission and next exam remain strict. Keep published validation default strict; historical mode only for main snapshot. Preserve existing scheduler interval and overlap protection; missing deadline or malformed snapshot must not silently finalize. CLI audit is read-only with bounded output and per-attempt school lock, not a cryptographic proof or global snapshot. Keep scores/IRT out of Phase 5.

## Batch 6.1 monitoring decisions

Use staff read-only polling rather than new WebSocket infrastructure. Keep 15s cadence, 12s request timeout, 30s error backoff and 50-row page; revisit after load testing. Distinguish deadline due from terminal, historical from live block, and recorded activity from connection state. No false absence or automatic finalization from monitoring. Teacher authorization is session assignment, not teaching assignment alone. Defer heartbeat and new supervisor mutations, preserve existing unblock.

## Batch 6.2 — Connection Monitoring & Supervisor Actions

20s heartbeat, 75s stale, 10s timeout; no false offline/cheating classification. Manual block keeps count. Extension 1–15 min per action, cumulative 30, no after-deadline resurrection or consuming later exam allocation. Both Admin and scheduled supervisor can act; no automatic compensation. Load/browser QA required.

## Batch 6.3 — Answer Evaluation Engine

- Reuse existing credit algorithms.
- Separate submission and evaluation transactions.
- Store evaluation results on existing attempt question rows.
- Use decimal(12,10) normalized credit.
- Keep essays pending manual grading.
- Exclude historical terminal attempts from automatic backfill.
- Require explicit targeted retry for failed evaluation.
- Preserve student-facing payloads.
- Maintain school-first locking.
- Defer final scoring and result publication.

## Batch 6.4 — Manual essay grading

Reuse pinned rubric and existing credit service. Grade after the session ends. Authorize administrators within their school and teachers by active subject/year/semester/historical roster class assignment. Keep automatic evaluation status separate from manual completion. Use append-only application-level revision ledger with optimistic revision checks and atomic projection updates. No grade publication or scoring mode change. Policy choices require client confirmation before acceptance.

## Batch 6.5 — Regular scoring and calculation revisions

Use pinned configuration and validated evaluated credits. Regular-v1 supports equal, type-total and relative individual weights with exact integer aggregation and final half-up rounding. Use a separate append-only calculation ledger and scheduled worker. Regrade creates a new revision; unchanged input is idempotent. No mutation of attempts, evaluation, grading, or publication. Keep response-based methods separate and pending validation. Score scale and rounding require client acceptance.

## Batch 6.6 — Cross-session cohort input

Use exact school/period/package/published-version/revision scope. No implicit equating.
Readiness is derived from all matching scheduled sessions and completed evaluations.
Draft blocks, cancelled excluded, no-main-start excluded without zero imputation.
Duplicate roster and invalid snapshots fail closed. Read-only bounded manifest first;
durable scoring run and closure gate before production scoring. No formula selection here.

## Batch 6.7 — Descriptive item statistics

Compute unweighted mean normalized credit, complementary empirical difficulty,
credit buckets, population SD and corrected item-rest correlation from READY
cohort only. No manual difficulty weighting or IRT parameters. Null for
undefined correlation. Reuse existing scope/readiness, no persistence or
publication before immutable scoring run and approved method. CLI summary only.