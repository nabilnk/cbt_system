# CBT System - Testing Checklist

## Phase 1 - Project Foundation

### Automated Test Suites

- Laravel Base Tests: 2
- Identity Foundation Tests: 11
- Authentication Tests: 19
- Layout Foundation Tests: 5
- Foundation Integration Tests: 9

Total: 46 test cases.

### SQLite Testing

Command:

php artisan test --do-not-cache-result

### MySQL Testing

Command:

php vendor/bin/phpunit --configuration=phpunit.mysql.xml --do-not-cache-result

Run PHPUnit directly for MySQL. Collision adds the default `--configuration` to
`artisan test`. Passing a second configuration caused a runner warning and exit
code 1 even though all 705 tests passed. The direct command selected
`phpunit.mysql.xml` and exited successfully.

### JavaScript Testing

```powershell
node --test "tests/JavaScript/*.test.mjs"
```

See [QA Automation](QA_AUTOMATION.md) for the isolation preflight and
[QA Backlog](QA_BACKLOG.md) for pending browser and manual scenarios.

### Foundation Acceptance Criteria

- [ ] SQLite automated tests passed
- [ ] MySQL automated tests passed
- [ ] Development database remains intact
- [ ] Authentication portals work correctly
- [ ] Role authorization works correctly
- [ ] School context enforcement works correctly
- [ ] Inactive account enforcement works correctly
- [ ] Session invalidation works correctly
- [ ] CSRF protection verified
- [ ] Staff layout works correctly
- [ ] Student layout renders correctly
- [ ] Sidebar and theme interactions work
- [ ] Frontend build successful
- [ ] Dependency security audit reviewed

## Testing Rules

Do not record a test as passed without
actual execution and verification.

Do not run destructive database operations
against the development database.

Do not commit testing credentials.

Review dependency vulnerability reports
before updating packages.

## Batch 2.2 - Academic Calendar Testing

- AcademicCalendarTest: 16 test cases

Coverage:
- Academic year CRUD
- Semester CRUD
- Date validation
- Duplicate and overlapping periods
- Active period management
- Deletion restrictions
- Role authorization
- School isolation
- Composite foreign key integrity
- Dashboard integration

Cumulative automated tests: 75

## Batch 2.3 - Master Catalog Testing

- MasterCatalogTest: 18 test cases

Coverage:
- Subject CRUD
- Class CRUD
- Subject code normalization
- Duplicate prevention
- Class academic year restrictions
- Active record deletion restrictions
- Academic year deletion protection
- Search and filtering
- Pagination
- School isolation
- Role authorization
- Composite foreign key integrity
- Dashboard statistics
- Empty academic year handling

Cumulative automated tests: 93

## Batch 2.4 - Teacher Management Testing

- TeacherManagementTest: 23 test cases

Coverage:
- Teacher management pages
- Teacher account creation
- Password hashing
- Global email uniqueness
- Protected field validation
- Password reset
- Database session revocation
- Inactive teacher authentication
- Teacher search and pagination
- Teacher assignment management
- Duplicate prevention
- Team teaching
- School isolation
- Academic year consistency
- Assignment status management
- Effective assignment filtering
- Exact assignment combination authorization
- Semester switching
- Historical assignment preservation
- Referenced master data protection
- Composite foreign key integrity
- Role authorization
- Dashboard statistics

Cumulative automated tests: 116

## Batch 2.5 - Student Management and Import Testing

- StudentManagementTest: 16 test cases
- StudentImportTest: 9 test cases

Coverage:
- Student management
- NISN authentication
- Leading zero preservation
- Password hashing and reset
- Database session revocation
- School and role isolation
- Student account deactivation
- License quota enforcement
- Enrollment history
- Class transfer
- Academic year switching
- Referenced class protection
- Current enrollment uniqueness
- Teacher roster authorization
- Dashboard integration
- Real XLSX template generation
- Excel preview without database mutations
- Duplicate NISN detection
- Formula and numeric NISN rejection
- Import quota revalidation
- Transaction rollback
- Import replay protection
- Preview ownership validation
- Active academic year revalidation

Cumulative automated tests: 141

## Batch 2.6 - Master Data Integration Testing

- MasterDataIntegrationTest: 16 test cases

Coverage:

- Integrated admin, teacher and student workflow
- Student transfer and teacher roster synchronization
- Semester switching
- Academic year switching
- Historical enrollment preservation
- Expired license behavior
- Import session isolation
- Import preview expiration
- Import replay protection
- Class change after preview
- License expiration after preview
- Invalid workbook structure
- Invalid NISN preview regression
- Oversized spreadsheet cell rejection
- Cross-school foreign key protection
- Cross-year foreign key protection
- Private response caching
- Administrator eligibility revalidation

Target cumulative automated tests: 157

## MySQL Concurrency Smoke Test

Script:
tests/Manual/mysql-quota-concurrency.php

Scenario:
Two independent PHP workers attempt to create
student accounts against one available license slot.

Expected:
- One successful student creation.
- One quota rejection.
- One student enrollment.
- No quota overflow.
- Temporary fixture cleanup.

This test is separate from PHPUnit.

## Phase 2 Final Acceptance

- [ ] SQLite regression tests
- [ ] MySQL regression tests
- [ ] MySQL concurrency smoke test
- [ ] Five successful concurrency repetitions
- [ ] Browser integration testing
- [ ] Dependency audit
- [ ] PHP syntax validation
- [ ] Frontend production build
- [ ] Git sensitive file inspection

## Batch 3.1 - Question Bank Foundation Testing

- QuestionBankFoundationTest: 23 test cases

Coverage:

- Admin and teacher question bank pages
- Six supported question types
- Draft creation
- Draft metadata updates
- Protected field validation
- Subject eligibility
- Teacher assignment authorization
- Question ownership
- Assignment revocation
- Semester switching
- School isolation
- Student access rejection
- Search and filtering
- Pagination
- Published metadata protection
- Historical version preservation
- Composite foreign key integrity
- Version number uniqueness
- Referenced subject protection
- Option key uniqueness
- Shared stimulus relationships
- Private scoring serialization

Target cumulative automated tests: 180

## Batch 3.2 - Objective Question Editor Testing

ObjectiveQuestionEditorTest: 25 test cases.

Coverage:

- Single choice persistence and editor reload
- Multiple choice proportional credit
- Categorical question persistence and credit
- Matching question persistence and credit
- Distractor support
- All or Nothing scoring
- Half Credit scoring
- Empty answer handling
- Transactional option replacement
- Answer key cardinality validation
- Duplicate and blank content rejection
- Unsupported credit method rejection
- Invalid list structure rejection
- Invalid target rejection
- Duplicate matching pair rejection
- Protected field validation
- Existing data preservation on validation failure
- Published version protection
- Outdated version ID rejection
- Teacher ownership authorization
- Teacher assignment revocation
- School isolation
- Student access rejection
- Unsupported question type rejection
- Invalid answer structure rejection
- Inconsistent scoring configuration rejection
- Transaction rollback

Target cumulative automated tests: 205

Acceptance checklist:

- [ ] ObjectiveQuestionEditorTest passed
- [ ] SQLite regression tests passed
- [ ] MySQL regression tests passed
- [ ] Browser manual testing passed
- [ ] Frontend build passed
- [ ] Client-facing interface reviewed

## Batch 3.3 - Written Question Editor Testing
WrittenQuestionEditorTest: 25 test cases.
Coverage: short-answer persistence, normalization, case sensitivity,
partial credit, blank/unmatched answers, full-credit requirement,
duplicate/invalid alternatives, count and length limits, essay rubric
persistence, private serialization, pending grading, normalized rubric credit,
invalid criterion keys/points, duplicate rubrics, protected/cross-type fields,
unsupported type rejection, preservation on invalid update, version protection,
role/ownership/assignment/school isolation, objective delegation,
invalid answer formats and inconsistent scoring configuration.
Target cumulative tests: 230.
- [ ] Written SQLite 25 passed
- [ ] Written MySQL 25 passed
- [ ] Full SQLite 230 passed
- [ ] Full MySQL 230 passed
- [ ] SQL and Tinker verification
- [ ] Manual UI regression and production build
## Batch 3.5 - Question Import Testing
QuestionImportTest: 25 tests.
Cover template roundtrip; all six scoring contracts; no persistence
on preview; invalid header, formulas, numeric cells, archive and XML
security; question field and row limits; invalid answer/rubric config;
shared stimulus and markup; embedded images from both formats;
invalid images and direct media IDs; expiration, replay, session and actor
binding; teacher access/revocation, cross-school/student authorization;
transaction and media rollback; protected payload and HTML escaping.
Target cumulative tests: 280 on SQLite and MySQL.

- [ ] Filtered tests SQLite and MySQL
- [ ] Full regression SQLite and MySQL
- [ ] Real Excel and Word manual verification
- [ ] Media and shared stimulus manual verification
- [ ] Authorization, history, UI review
- [ ] Production build and dependency audit

## Batch 3.6 - Question Bank Integration Testing
QuestionBankIntegrationTest: 25 tests. Target cumulative 305.
Coverage: all six publication types, incomplete and inconsistent data, missing media, published immutability, revision copy, historical scoring, duplicate revisions, missing and stale tokens, invalid-write preservation, assignment/tenant/role scope, historical media and imported draft publication.
- [ ] SQLite 305 passed
- [ ] MySQL 305 passed
- [ ] Manual publication and revision all six types
- [ ] Two-tab conflict and media rollback checks
- [ ] Excel and Word integration
- [ ] Route, UI, build and security review
- [ ] Documentation and Git push

## Batch 4.1 - Exam Foundation
ExamFoundationTest: 25 tests; cumulative target 330.
Coverage: admin routes, empty states, calendar validation, duplicate codes, overlapping periods, protected fields, stale revisions, archive rules, package and V1 creation, stable period dates, immutable identity, published protection, inactive subject, school isolation, role scope, revoked actor, composite FK and transaction rollback.
- [ ] 25 SQLite ExamFoundationTest passed
- [ ] 25 MySQL ExamFoundationTest passed
- [ ] 330 SQLite full regression passed
- [ ] 330 MySQL full regression passed
- [ ] Manual browser QA (if deferred, keep pending)
- [ ] SQL verification (development tables may be empty)
- [ ] UI/build review
- [ ] Documentation and Git push

Outstanding: Batch 3.6 manual QA; real concurrent requests/load testing; master-data referential UI guard and semester date governance integration.

## Batch 4.3 - Exam Question Assignment

25 ExamQuestionAssignmentTest methods: catalog scope and pagination, latest
published versions, random selection, all six types and credit integrity,
ordering and clear, weight persistence, invalid JSON and protected fields,
duplicate identity, max count, invalid subject/draft/version, pinned history,
composition warnings, scoring mode isolation, stale revision, read-only exam,
rollback, cross-school/role isolation and composite FK.
Target cumulative tests: 380 SQLite and 380 MySQL.

- [ ] New suite SQLite passed
- [ ] New suite MySQL passed
- [ ] Full regression SQLite passed
- [ ] Full regression MySQL passed
- [ ] SQL verification
- [ ] UI / browser manual testing (mark only if performed)
- [ ] Production build
- [ ] Git push

## Batch 4.4 - Practice Mode
- [ ] ExamPracticeTest SQLite (25 tests)
- [ ] ExamPracticeTest MySQL (25 tests)
- [ ] ExamFoundationTest / ExamConfigurationTest / ExamQuestionAssignmentTest regression
- [ ] Full SQLite (target 405)
- [ ] Full MySQL (target 405)
- [ ] SQL schema and overlap audit
- [ ] Route and security audit
- [ ] Frontend production build
- [ ] Manual browser QA (pending unless actually performed)

Coverage: mandatory configuration, all six question types, duration and instructions,
selection shape and limits, protected fields, unweighted storage, two-way catalog
exclusion and overlap, filter/random, historical pinning, duplicate identity,
invalid versions, reorder, concurrent revision, published version protection,
invalid replacement and rollback, tenant isolation, FK, teacher/student rejection.
Manual QA backlog: Batch 3.6, 4.1, 4.2, 4.3 remain pending unless performed.

## Batch 4.5 - Exam Sessions

25 ExamSessionTest methods: route and form availability, ordered pinned versions and UTC timing, enrollment and class splitting, schedule bounds including practice, code and input validation, package readiness, target class/teacher eligibility, participant/supervisor conflicts, duplicate enrollment, roster refresh, stale revision and protected field rejection, stale package detection, token hash/rotation/expiry/invalidation/no-store, cancellation, isolation, rollback and composite FK.

- [ ] ExamSessionTest SQLite 25 passed
- [ ] ExamSessionTest MySQL 25 passed
- [ ] Full SQLite regression 430 passed
- [ ] Full MySQL regression 430 passed
- [ ] SQL schema/audit
- [ ] Blade and Vite build
- [ ] Manual browser QA (pending if skipped)
- [ ] Documentation and Git push

## Batch 4.6 — Exam Management Integration
- [ ] 25 ExamManagementIntegrationTest SQLite passed
- [ ] 25 ExamManagementIntegrationTest MySQL passed
- [ ] 455 full regression SQLite passed
- [ ] 455 full regression MySQL passed
- [ ] Route, syntax, Blade, Vite and SQL audit
- [ ] Manual QA Batch 3.6 (pending until performed)
- [ ] Manual QA Batch 4.1 (pending until performed)
- [ ] Manual QA Batch 4.2 (pending until performed)
- [ ] Manual QA Batch 4.3 (pending until performed)
- [ ] Manual QA Batch 4.4 (pending until performed)
- [ ] Manual QA Batch 4.5 (pending until performed)
- [ ] Manual QA Batch 4.6 (pending until performed)
- [ ] Documentation and phase milestone

Before production: browser QA backlog, full participant lifecycle, load/concurrency tests, active exam license policy, supervisor authorization, security and deployment audit. Automated tests are not equivalent to full acceptance testing.

## Batch 5.1 — Student Admission
- [ ] ExamAdmissionTest: 25 SQLite passed
- [ ] ExamAdmissionTest: 25 MySQL passed
- [ ] Full regression: 480 SQLite passed
- [ ] Full regression: 480 MySQL passed
- [ ] Blade compile and Vite build
- [ ] UTC verification and read-only SQL audit
- [ ] Manual browser QA: pending unless Step 12 actually executed
- [ ] Prior manual backlog: Batch 3.6, 4.1–4.6 still pending unless separately executed
- [ ] Future: browser handoff/recovery, E2E attempt, multi-device, automatic rotation, security and load tests before production

## Batch 5.2 — Attempt Foundation and Controlled Recovery
- [ ] ExamAttemptRecoveryTest: 25 SQLite passed
- [ ] ExamAttemptRecoveryTest: 25 MySQL passed
- [ ] Full regression: 505 SQLite passed
- [ ] Full regression: 505 MySQL passed
- [ ] Blade compile / Vite build / read-only SQL audit
- [ ] Manual browser recovery QA: pending unless Step 12 actually done
- [ ] Previous manual backlog: 3.6, 4.1–4.6, 5.1 pending
- [ ] Future: ongoing attempt transfer with timer/answers preserved, end-to-end, concurrency, load and browser/device QA

## Batch 5.4 — Main Exam Engine
- [ ] 25 MainExamEngineTest SQLite / MySQL
- [ ] 555 full regression SQLite / MySQL
- [ ] Syntax, routes, Blade and Vite
- [ ] Manual: six types, shuffle on/off, refresh, free/sequential navigation, deadline, media, stale tab, recovery
- [ ] Pending manual QA: 3.6, 4.1–4.6, 5.1–5.3 (and 5.4 if skipped)

## Batch 5.5 — Autosave
- [ ] 25 ExamAutosaveTest SQLite / MySQL
- [ ] 580 full regression SQLite / MySQL
- [ ] 7 Node mock queue tests (separate from PHPUnit)
- [ ] Syntax/routes/Blade/Vite
- [ ] Manual: actual browser debounce, six types, offline/reconnect, timeout/retry, flag, navigation, stale tabs, recovery, private media, BFCache, accessibility and dark mode
- [ ] Pending manual QA 3.6, 4.1–4.6, 5.1–5.4 (and 5.5 if skipped)

## Batch 5.6 — Security
- [ ] ExamSecurityTest 25/25 SQLite
- [ ] ExamSecurityTest 25/25 MySQL
- [ ] Full suite 605/605 SQLite and MySQL
- [ ] 13 JavaScript mock tests (7 autosave + 6 security)
- [ ] Manual QA fullscreen/visibility, navigation false positives, network, tolerance, block/unblock, recovery, browser compatibility, deadline, accessibility
- [ ] Pending manual QA 3.6, 4.1–4.6, 5.1–5.5 remains tracked

## Batch 5.7 — Submission

- Verify flexible/minimum/blocking and exact deadline.
- Verify manual confirmation, stale revision, duplicate submit and old browser denial.
- Verify due main/practice finalization, offline/blocked participants, rollback and repeated worker.
- Verify multi-exam order and no fabricated completion.
- Verify 25 new PHPUnit tests, 630 cumulative per database, 18 JavaScript mock tests.
- Manual QA: PENDING unless scenarios actually executed; include worker running, network loss, browser recovery and real fullscreen.

## Batch 5.8 — Exam Engine Integration

- Confirm 25 ExamEngineIntegrationTest cases pass on SQLite and MySQL.
- Confirm 655 cumulative PHPUnit tests per database and 18 JavaScript mock tests.
- Confirm migration status, Blade, Vite, route and scheduler verification.
- Run read-only integrity audit; record checked/invalid/due and investigate anomalies.
- Manual QA: PENDING unless actual E01–E20 scenarios and evidence recorded.
- Outstanding: manual QA 3.6, 4.1–4.6, 5.1–5.8; browser/network, real concurrency, 25–500 load, deployment scheduler monitoring, backup/restore and receipt retention.

## Batch 6.1 — Exam Monitoring

- Confirm 25 ExamMonitoringTest cases pass on SQLite/MySQL.
- Confirm 680 cumulative PHPUnit tests per DB and 23 JavaScript mock tests.
- Verify 8 staff GET routes, Blade/Vite, unchanged scheduler and read-only audit.
- Verify access isolation, full roster counts, multi-exam status, due and historical block, privacy, polling and no exam table mutation.
- Manual QA M01–M25: PENDING unless actually executed and evidence recorded.
- Outstanding manual QA 3.6, 4.1–4.6, 5.1–5.8, 6.1, browser/network/concurrency/load/deployment/backup/retention before production.

## Batch 6.2 — Connection Monitoring & Supervisor Actions

Target 25 ExamSupervisorActionsTest per DB, 705 total, 28 JS. Verify M01–M25, audit, finalizer, no old test changes. Manual QA 3.6, 4.1–4.6, 5.1–5.8, 6.1–6.2 PENDING unless actually verified.

## Batch 6.4 — Manual Essay Grading

Automated test coverage:

- Admin and teacher grading authorization
- Pinned question version and rubric
- Initial grading and regrading
- Revision conflict protection
- Regrade reason validation
- Invalid rubric points rejection
- Empty answer handling
- Teacher assignment revocation
- School and role isolation
- Closed session eligibility
- Automatic evaluation prerequisite
- Objective question protection
- Grading completion filters
- Transaction rollback
- Private media authorization
- Student answer escaping
- Evaluation idempotency
- Original answer preservation

### Regression Results

- [x] 20 new automated test cases passed
- [x] SQLite: 748 tests passed
- [x] MySQL: 748 tests passed
- [x] JavaScript: 28 tests passed
- [x] Frontend production build passed
- [ ] Manual browser QA — deferred
- [ ] Multi-process concurrency testing — deferred
- [ ] Production load testing — deferred

Results confirmed by the developer.
Manual QA will be executed during the final QA phase.
## Batch 6.5 — Regular Scoring

Target 31 new tests (12 pure unit + 19 feature), 779 cumulative PHP tests per DB and 28 JS. Coverage: three modes, exact rounding and maximum question count, invalid config/credits/weights, all six types, blank and partial credit, manual grading and regrade, scheduler, auto-submission, historical and response-based exclusion, school isolation, idempotency, rollback, corrupt ledger/projection rejection, original row preservation and student privacy.

Actual results: [record SQLite/MySQL targeted/full counts, assertions, exit codes, JS and build]. Manual QA, multi-process concurrency and load remain PENDING. No production acceptance claim.

## Batch 6.8 — Research validation

- [ ] Standalone synthetic lab: 16 checks (mark only after local PASS)
- [ ] Real-data calibration and fit
- [ ] Sample-size and stability study for selected model
- [ ] Client approval of algorithm, scale and cohort policies
- [ ] Scoring run persistence, concurrency, publication and final QA

Research lab is not part of PHPUnit. Existing baseline from Batch 6.7 remains 817 PHP tests per database and 28 JS tests; no new PHPUnit tests in Batch 6.8.