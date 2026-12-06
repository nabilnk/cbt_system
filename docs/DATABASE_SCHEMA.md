# CBT System - Database Schema

## Identity Foundation

### schools

- id: Primary key
- name: School name
- code: Unique school code
- timezone: School timezone
- is_active: Operational status
- created_at
- updated_at

### Branding Fields

- app_name: nullable string, maximum 80 characters
- logo_path: nullable string

The application name falls back to config('app.name')
when no custom name is configured.

School branding is editable by the school's administrator.
School code, status and timezone remain operator-controlled.

### users

- id: Primary key
- school_id: Foreign key to schools
- name: User name
- email: Nullable, globally unique
- nisn: Nullable, 10-character string
- role: admin, teacher, student
- password: Hashed password
- is_active: Account status
- email_verified_at
- remember_token
- created_at
- updated_at

## Relationships

- School has many Users.
- User belongs to one School.

## Constraints

- Every user must belong to a valid school.
- NISN is unique within a school.
- School deletion is restricted
  while related users exist.
- Only supported application roles are permitted.

## Indexes

- Unique school code
- Unique user email
- Unique school_id and nisn
- Composite school_id, role and is_active

## Future Modules

- School settings
- Licensing
- Student profiles
- Teacher profiles
- Academic master data
- Teacher assignments
- Exam and question management
- Exam execution
- Scoring and reporting

## school_licenses

- id: Primary key
- school_id: Unique foreign key to schools
- expires_on: License expiration date
- student_limit: Maximum number of student accounts
- created_at
- updated_at

Relationship:
School has zero or one SchoolLicense.

License expiration is inclusive of the expiration date
in the school's timezone.

License status and remaining capacity are computed dynamically.

## academic_years

- id: Primary key
- school_id: Foreign key to schools
- label: Generated academic year label
- starts_on: Start date
- ends_on: End date
- is_active: Boolean, default false
- created_at
- updated_at

Constraints:
- Unique school_id and label
- Unique school_id and id
- Restrict school deletion

Relationships:
- Belongs to School
- Has many Semesters

## semesters

- id: Primary key
- school_id: Foreign key to schools
- academic_year_id: Academic year reference
- number: 1 for Ganjil, 2 for Genap
- starts_on: Start date
- ends_on: End date
- is_active: Boolean, default false
- created_at
- updated_at

Constraints:
- Unique academic_year_id and number
- Composite foreign key ensures school ownership
- Restrict academic year deletion

Relationships:
- Belongs to School
- Belongs to AcademicYear

## subjects

- id: Primary key
- school_id: Foreign key to schools
- code: Unique subject code within school
- name: Subject name
- is_active: Boolean, default true
- created_at
- updated_at

Constraints:
- Unique school_id and code
- Unique school_id and id
- Restrict school deletion

Relationship:
- Belongs to School

Subject codes are normalized to uppercase.

Subjects are reusable across academic years.

## school_classes

- id: Primary key
- school_id: Foreign key to schools
- academic_year_id: Academic year reference
- grade: Integer between 1 and 12
- name: Class group name
- is_active: Boolean, default true
- created_at
- updated_at

Constraints:
- Unique academic_year_id, grade and name
- Unique school_id and id
- Composite foreign key ensures school ownership
- Restrict academic year deletion

Relationships:
- Belongs to School
- Belongs to AcademicYear

Class display names combine grade and name.

Class academic year ownership is immutable
through the administrative update workflow.

## teacher_assignments

- id: Primary key
- school_id: School reference
- teacher_id: User reference with teacher role
- subject_id: Subject reference
- academic_year_id: Academic year reference
- semester_id: Semester reference
- school_class_id: Class reference
- is_active: Boolean, default true
- created_at
- updated_at

Constraints:
- Unique teacher, subject, semester and class combination
- Composite foreign keys enforce school ownership
- Composite foreign keys enforce academic year consistency
- Referenced records cannot be deleted

Relationships:
- Belongs to School
- Belongs to User as teacher
- Belongs to Subject
- Belongs to AcademicYear
- Belongs to Semester
- Belongs to SchoolClass

Teacher role eligibility is enforced by the application.

Additional composite unique indexes are installed on
users, semesters and school_classes.

## Student Identity

Student accounts use the existing users table.

- role: student
- nisn: 10-digit string
- gender: L or P
- email: null
- password: hashed credential

Student NISN values are unique within each school.

## student_enrollments

- id: Primary key
- school_id: School reference
- student_id: Student user reference
- academic_year_id: Academic year reference
- school_class_id: Class reference
- current_slot: 1 for current placement, null for history
- started_at
- ended_at
- created_at
- updated_at

Composite foreign keys enforce school ownership
and academic year consistency.

A unique constraint prevents multiple current
placements for one student in an academic year.

Class transfers preserve historical enrollment records.

## student_imports

- id: Primary key
- school_id: School reference
- admin_id: Administrator reference
- token: Unique import identifier
- student_count: Number of imported students
- created_at
- updated_at

Stores successful import metadata.
Does not store plaintext passwords or original workbooks.

## questions

Stable question identity.

- id: Primary key
- school_id: School reference
- subject_id: Subject reference
- created_by: User reference
- type: QuestionType enum
- created_at
- updated_at

Subject and question type are immutable through
the current administrative workflow.

Composite foreign keys protect school ownership.

## question_versions

Version-specific question data.

- id: Primary key
- school_id
- subject_id
- question_id
- created_by
- stimulus_id: Nullable stimulus reference
- version_number
- status: draft or published
- title: Internal question title
- competency: Nullable competency metadata
- tags: Nullable JSON
- prompt: Nullable question content
- response_config: Nullable JSON
- scoring_config: Nullable JSON
- published_at
- created_at
- updated_at

Constraints:
- Unique question_id and version_number
- Composite foreign key protects question ownership
- Stimulus must belong to the same school and subject

The draft metadata workflow cannot modify
published versions.

## question_options

Version-specific response options.

- id: Primary key
- school_id
- question_version_id
- option_key
- group_key: Nullable
- content: Nullable
- position
- created_at
- updated_at

Constraints:
- Unique option key within each version
- Unique position within each version
- Composite foreign key protects school ownership

## question_stimuli

Shared supporting material for questions.

- id: Primary key
- school_id
- subject_id
- created_by
- title
- content
- created_at
- updated_at

Stimuli may be referenced by multiple question versions
within the same school and subject.

Future stimulus editing must preserve material
referenced by published question versions.

## Batch 3.4 - Rich Question Content and Media

question_versions.rich_content (nullable JSON):
- Map keyed by prompt or stable option_key.
- Each entry stores source and plain fallback.
- Serialized model hides rich_content.
- Only the latest draft is mutable through the editor.

question_stimuli.rich_source (nullable longText):
- Limited rich markup. Existing content remains plain fallback.
- New snapshots are created instead of updating existing stimulus content.

question_media:
- id, school_id, subject_id, origin_question_id, created_by
- path (unique), mime, bytes, width, height
- created_at, updated_at
- Composite foreign keys scope origin question and creator to the school.
- Immutable encoded PNG/JPEG files on the private question_media disk.
- Origin question images may be referenced by a stimulus shared with other same-subject questions.
- References are validated at the application layer; JSON/source references are not database foreign keys.

## question_imports

Successful question import receipt: id, school_id, subject_id,
actor_id, token (unique UUID), format (xlsx/docx), question_count,
created_at, updated_at. Composite foreign keys protect tenant ownership.
Preview data is not stored in this table.

## question_import_items

id, school_id, subject_id, question_import_id, question_id (unique).
Composite foreign keys enforce consistent school and subject for the
receipt and imported question. Restrictive deletes preserve audit history.

## Batch 3.6 - Version lifecycle

question_versions.draft_revision: unsigned bigint default 0.
The pair (version ID, draft_revision) is a concurrency token.
Each successful draft mutation increments the revision within the school-locked transaction.
Published versions retain their content, scoring, options and stimulus reference.
A new revision copies the latest published version to a fresh draft with a new ID and revision 0.
Question media remains attached to the question identity. Shared stimuli are immutable snapshots.

## Batch 4.1 - Exam Foundation

exam_periods: school_id, academic_year_id, semester_id, code, name, starts_on, ends_on, created_by, revision, archived_at, timestamps. Unique (school_id, semester_id, code), composite FKs to calendar and creator.
exam_packages: school_id, exam_period_id, subject_id, created_by, timestamps. Composite school-scoped FKs; identity immutable via application.
exam_versions: school_id, exam_package_id, created_by, version_number, status, title, description, draft_revision, published_at, timestamps. Unique (exam_package_id, version_number), composite school-scoped FKs.
All referenced records use restrictive deletion. All dates in exam_periods represent school-local calendar dates. Actual session/attempt timestamps will be modeled separately.

## Batch 4.2 - Exam Configuration
- exam_versions.exam_config: nullable JSON schema v1.
- exam_version_classes: school_id, exam_version_id, school_class_id; PK (exam_version_id, school_class_id), composite restrictive FKs to exam_versions and school_classes. Year compatibility enforced by service under school lock.
- No existing table dropped; no question/scoring schema changes.

## Batch 4.3 - Exam Version Questions

- exam_version_questions: id, school_id, exam_version_id,
  question_version_id, position, weight_points (default 1), timestamps.
- Unique (exam_version_id, question_version_id) and (exam_version_id, position).
- Composite restrictive FK (school_id, exam_version_id) -> exam_versions(school_id,id).
- Composite restrictive FK (school_id, question_version_id) -> question_versions(school_id,id).
- Subject match, published status, unique question identity and contiguous positions
  are validated in ExamQuestionService. No duplicate question content storage.

  ## Batch 4.4 - Practice Configuration and Questions

exam_versions: nullable JSON practice_config.
exam_version_practice_questions: id, school_id, exam_version_id,
question_version_id, position, timestamps.
Composite foreign keys (school_id, exam_version_id) and
(school_id, question_version_id) restrict deletion of referenced versions.
Unique (exam_version_id, question_version_id), (exam_version_id, position).
Application validates subject, publication, distinct identity, and cross-list overlap.
No weight_points column, no attempts or student answers in this table.

## Batch 4.5 - Exam Session Tables

- exam_sessions: period, code/name, school timezone, UTC start/end, draft/scheduled/cancelled status, revision, enrollment_mode, token TTL/hash/valid window, creator, timestamps.
- exam_session_exams: ordered exam_version_id references, planned_revision, main_minutes and practice_minutes.
- exam_session_classes: selected class references.
- exam_session_participants: explicit student and class snapshot per session.
- exam_session_supervisors: assigned teacher references.

School-scoped composite foreign keys and unique keys prevent cross-school references and duplicate child rows. Service validates class year, user role/activity, package identity, published question composition, schedule and enrollment. Rows are retained for cancelled plans; no hard delete.

## Batch 4.6 — Lifecycle integration

No new tables or columns. Reuse exam_versions status/published_at/draft_revision; exam_version_classes, exam_version_questions, exam_version_practice_questions; exam_sessions status/revision and token fields; exact exam_session_exams version IDs, planned revisions and durations. Existing FKs and unique keys unchanged. All invariants beyond FK enforcement are checked by application transactions; direct privileged DB writes are outside immutability guarantees.

## Batch 5.1 — exam_session_admissions

Columns: id, school_id, exam_session_id, student_id, browser_hash (HMAC-SHA256, hidden), admitted_at (UTC), timestamps. Unique (exam_session_id, student_id), unique (school_id,id), composite school FKs to exam_sessions/users and FK (exam_session_id,student_id) to the existing participant snapshot. Restrict deletes; no plaintext token/session ID; no attempt row. Grant does not depend on session revision, because token rotation increments revision without changing authorization eligibility.

## Batch 5.2 — exam_attempts, exam_admission_recoveries
exam_attempts: id, school_id, exam_session_id, student_id, exam_version_id, planned_revision, status, prepared_at, submitted_at nullable, timestamps. Unique session/student/version; same-school FK to session/student/version, composite FK to admission session/student and scheduled exam session/version. Only prepared produced in 5.2. Recovery: id, school_id, exam_session_admission_id, unique reference, hidden from/to HMAC, reason, pending/approved/rejected/superseded, expires_at, decided_by, decision_reason, decided_at, timestamps. Expired computed at read/decision. Composite school FKs to grant and deciding user. Restrict deletes. All times UTC.

## Batch 5.3 — Practice storage
exam_attempts gains nullable practice_started_at, practice_deadline_at, practice_finished_at, practice_finish_reason and practice_revision (default 0). exam_practice_answers has school_id, exam_attempt_id, question_version_id, nullable JSON answer, saved_at and timestamps. Unique attempt/question, school-composite restrictive foreign keys. Practice membership and state checked transactionally in service. No score or IRT data.

## Batch 5.4 — Main engine snapshot
exam_attempts adds nullable main_started_at, main_deadline_at, main_revision default 0, current_position default 0. exam_attempt_questions: school_id, exam_attempt_id, question_version_id, position, weight_points, JSON option_order {items, targets}, nullable JSON answer, nullable saved_at and timestamps. Unique attempt/position and attempt/question, school-composite restrictive FKs. Service verifies pinned assignment membership and permutations. Practice answers remain in exam_practice_answers. No score columns.

## Batch 5.5 — Autosave support
exam_attempt_questions adds flagged BOOLEAN default false. exam_main_sync_receipts stores school_id, exam_attempt_id, request_id (36-char UUIDv4), fingerprint (64-char keyed SHA256 digest), ack JSON and timestamps. Unique attempt/request_id and restrictive school-composite attempt FK. Ack contains only request/attempt IDs, revision, destination, changed question position/answered/flagged and answered count; no raw answer, scoring or token. Receipt and mutation atomic. Keep receipts while active; retention and load sizing pending.

## Batch 5.6 — Security state and audit
exam_attempts adds violation_total, violation_cycle, security_epoch (default 0), nullable blocked_at/last_violation_at UTC. exam_security_events stores scoped attempt/actor, nullable event_id UUID unique per attempt, security_epoch, kind, counted, blocked_after, total_after, cycle_after, nullable reason, occurred_at UTC, timestamps. Composite restrictive FKs; no answer, token or browser hash in audit. Unblock events have null event_id and reason. Suppressed events retained without increment.

## Batch 5.7 — Finalization indexes

exam_attempts uses existing status submitted/auto_submitted, submitted_at and main_revision. Index ea_main_due_idx (status, main_deadline_at, id) and ea_practice_due_idx (status, practice_deadline_at, id) support worker lookups. No new answer tables, scoring columns or changes to snapshot/receipt identity.

## Batch 5.8 — Integrity audit

No migrations, tables or columns added. Existing Phase 5 schema retained. Audit reads attempt identity, scheduled references, practice/main clocks, responses, snapshot, sync receipt metadata and security counters/events. Historical terminal timestamps are checked using in-memory validation only. Invalid rows must be investigated, not auto-repaired. Audit output contains only internal IDs and category, not response payloads.

## Batch 6.1 — Monitoring read model

No migration/table/column added. Monitoring aggregates persisted answer presence, flags and timestamps in SQL without selecting response content. Roster, scheduled order and attempt identities remain authoritative. Current aggregation scans the full session; verify query plans and load before production.

## Batch 6.2 — Connection Monitoring & Supervisor Actions

exam_attempts.extra_minutes default 0. exam_attempt_heartbeats unique attempt, tenant FK, internal binding_hash and seen_at. exam_time_extensions scoped actor/attempt FKs, minutes, cumulative total, before/after deadlines, UTC occurrence, reason; unique attempt/total. Ledger is append-only by application service.

## exam_regular_scores (Batch 6.5)

Internal regular calculation revisions: id, school_id, exam_attempt_id, revision (unsigned integer), algorithm (varchar 32), score decimal(5,2), input_hash char(64), input_snapshot JSON, essay_grade_watermark unsigned bigint, calculated_at UTC datetime. Unique (exam_attempt_id, revision), index (school_id, exam_attempt_id, essay_grade_watermark), composite FK (school_id, exam_attempt_id) to exam_attempts(school_id,id) with restricted delete. Append-only through service; no raw answers. Historical scores are not published results.