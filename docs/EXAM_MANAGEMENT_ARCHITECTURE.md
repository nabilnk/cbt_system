# Exam Management Architecture

## Batch 4.1 - Exam Period and Exam Foundation

ExamPeriod groups exams within a school and academic semester. Its dates are local calendar dates, not attempt timestamps. The school/year/semester relationship is protected by composite foreign keys. Codes are unique per school and semester; overlapping periods are allowed. The period calendar identity is immutable. Dates lock after the first exam package. Only empty periods may be archived in Batch 4.1.

ExamPackage stores immutable school, period, subject and creator identity. ExamVersion stores versioned exam metadata. Creating a package creates a single draft version V1. Editing the draft preserves its ID and advances draft_revision. The published state is reserved for a later lifecycle; no publication route exists. A future exam must pin explicit published question version IDs and explicit exam version IDs, never dynamically load the latest draft.

ExamFoundationService validates and serializes all mutations under a school row lock with a fresh administrator authorization check. Period revisions and exam version/revision pairs prevent stale edit overwrites. Period creation and package/version creation are transactional. Admin only until class/session-scoped teacher permissions are implemented. No student access.

Future integration: class targets, rules/weights, question selection, practice, session ordering, enrollment, supervisors, tokens, publication, and participant delivery. VN/IRT method and scale remain separate and subject to confirmation. No exam attempt or actual scoring is implemented in Batch 4.1.

Limitations: master-data deletion is protected at DB constraint level; friendly deletion guards and calendar-change governance need integration. Same-school writes are serialized; real concurrency/load tests remain pending. Archive restoration and nonempty archive lifecycle are not implemented. No manual QA result is inferred from automated tests.

## Batch 4.2 - Exam Package Configuration

Exam configuration is version-scoped. exam_versions.exam_config stores schema v1; exam_version_classes stores version-specific class targets. An unconfigured draft has null config and no targets. Class targets must be active and match school and period academic year at write time. Eligibility is revalidated at package publication and enrollment; no participants are enrolled yet.

ExamFoundationService::mutateDraft shares school lock, fresh admin authorization, latest draft ID and revision check with metadata updates. ExamConfigurationService validates fields, replaces target rows and assigns config in one transaction. Any successful mutation increments draft_revision once.

Submit modes: flexible, minimum (strictly below duration), blocking. Navigation: free or sequential forward-only. Regular weights: equal, by_type (six integer percentages sum 100), per_question (assignment pending). Response-based mode has no manual weights or operational formula. No final scoring algorithm implemented.

Randomization settings are for attempt ordering. show_result permits access only after authorized release. Fullscreen, desktop-only and single active device are fixed policies. Tolerance 0–20 means allowed unique violations before blocking. Actual enforcement, deduplication and attempt lifecycle are pending.

Publication still unavailable. Selected question types and weights must be reconciled before publication. Target IDs do not freeze class membership or display labels; enrollment and class snapshot policy are deferred.

## Batch 4.3 - Question Assignment and Version Pinning

ExamVersion::questionAssignments returns ordered ExamVersionQuestion rows.
Each assignment pins a published question_version_id. It does not follow
Question::latestVersion. Existing historical versions stay assigned when
new question drafts or publications appear. No scoring or media is copied.
Catalog is scoped to school and package subject; latest published version
per question is shown even if a newer draft exists. Catalog returns only
staff metadata and a protected historical detail link.

Search and type filters, pagination (25 rows), add page and random selection
across the filtered pool are supported. Random assembly is distinct from
per-attempt shuffle. Maximum 200 assignments per version. Only one version
per question identity is accepted. Position is server-derived (1..N).
Individual weights are positive relative integer points (1..1000; default 1).
They are retained across configuration mode changes, but used only in
regular/per_question. Equal and by_type scoring ignore individual points.
By_type draft warnings identify missing weighted types and selected zero-weight types.
Response-based scoring is not implemented here.

All writes reuse ExamFoundationService::mutateDraft, school lock,
version_id and draft_revision. Validate before replace; atomic transaction.
Published exam versions are read-only. Package publication/revision lifecycle,
final composition validation and class/media revalidation are deferred to 4.6.
No student delivery, scoring persistence or participant attempts exist yet.
Database FKs enforce school identity, not subject or question identity
uniqueness across versions; these are additionally enforced by the service.

## Batch 4.4 - Mandatory Practice Configuration

Practice is mandatory for an exam version. The configuration is stored separately
from the main exam_config: practice_config schema_version 1, required true,
duration_minutes (1-60), instructions (plain text, required, max 5000 characters).
Defaults are UI defaults only; persisted config is null until saved.

ExamVersionPracticeQuestion links 1-20 published question versions to an exam
version with contiguous positions. No scoring weight is persisted. All six types
are supported. Shared catalog excludes identities used in the opposite list.
Practice and main assignments must not overlap by question_id, even across versions.
Both write paths use ExamFoundationService::mutateDraft for authorization,
revision checks and atomic commits. Historical published question versions are pinned.

Practice configuration and rows are part of the exam version snapshot.
At package publication/revision (4.6), validate and copy these as appropriate.
Session scheduling must budget practice plus main duration separately.
Participant practice attempts, completion enforcement, instructions display,
answer storage, timers and scoring isolation in the engine are not yet implemented.
Practice must not enter main scores or statistical scoring cohorts.

## Batch 4.5 - Multi-Exam Sessions and Enrollment

Admin-only session planning. A session belongs to one exam period and contains ordered exam version references, class targets, an explicit participant roster and assigned active teachers. Draft package versions are permitted for planning only. `planned_revision` and duration snapshots detect stale plans; no automatic upgrade of pinned package version IDs. Status draft/cancelled supported; scheduled reserved for the publication and scheduling gate.

Schedule uses school-local input with frozen timezone and UTC storage. Window must fit period and cover sum of practice and main durations. Overlap is checked per student and supervisor, using half-open intervals. The same student cannot register for the same package across non-cancelled sessions in the period. All chosen classes must be eligible for every package. Enrollment can include all active students in selected classes or a selected subset; class splitting across sessions is supported. Roster refresh is explicit on saving a draft. School lock, revision guard and atomic replacement protect mutations.

Token is manually issued/rotated, random 12-character hexadecimal, password hash only in persistent session model, valid from max(start, issue time) to min(valid_from+TTL, end). A change/cancellation clears token. Token is only a planning token; no student admission in Batch 4.5. Scheduled state must be gated by complete publication and revalidation in Batch 4.6. Admission, automatic rotation, rate limits on guesses, and attempt state are future exam engine work.

Limits: 10 exams, 500 students, 100 classes, 20 supervisors, 24-hour window, 5–120 min TTL. Selected roster list is loaded for the period; optimize for large schools later. No live monitoring, actual session start, attempt persistence, automatic rollover, or retake workflow yet.

## Batch 4.6 — Publication and Scheduling Lifecycle

Exam packages start with draft V1. Publication validates canonical configuration, target classes, main/practice composition, exact published question references, scoring contracts, rich text, stimuli and referenced media. Publication bumps draft_revision. All draft writes share the existing school-locked transaction guard. A revision copies metadata, configuration, class targets, ordered main and practice references into a new draft; historical versions are immutable through application services. No automatic reference upgrade.

A draft session may reference draft or published packages for planning. Scheduling requires all pinned versions published and matching planned_revision, future start, valid period, exact current roster, active supervisors, valid class targets, sufficient duration, no conflicts/duplicate package enrollment and an active license covering the end date. Schedule compares recomputed plan with saved plan rather than replacing it. Scheduled rows are immutable, except token rotation and cancellation before start. Transition invalidates planning token. Cancel retains history. Tokens are still manually issued/rotated and hashed. Scheduled is not an attempt or live state.

Phase 5 admission must verify scheduled state, server clock, exact enrollment, active account/school, token validity/hash, license policy and previous-exam completion. Revalidate runtime eligibility; do not rely only on scheduling. No public/student exam endpoints yet. Automatic token rotation, attempt admission, fullscreen, autosave and scoring are deferred.