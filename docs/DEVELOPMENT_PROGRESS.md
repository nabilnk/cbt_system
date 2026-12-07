# Development Progress

## Current Phase
Phase 6 — Monitoring & Scoring
## Current Batch

Batch 6.4 — Manual Essay Grading completed.
Next: Batch 6.5 — Regular Scoring Engine.

## Batch 1.1 Checklist

- [x] Environment validation
- [x] Laravel installation
- [x] MySQL database setup
- [x] Environment configuration
- [x] Initial migrations
- [x] Frontend dependencies
- [x] Git initialization
- [x] Project documentation
- [x] Initial testing
- [x] Initial commit

## Roadmap

- [x] Phase 0 - Engineering Preparation
- [x] Phase 1 - Project Foundation
- [ ] Phase 2 - Master Data and Licensing
- [ ] Phase 3 - Question Management
- [ ] Phase 4 - Exam Management
- [ ] Phase 5 - Exam Engine
- [ ] Phase 6 - Monitoring and Scoring
- [ ] Phase 7 - Reporting and Finishing
- [ ] Phase 8 - Production Readiness

## Batch 1.1 Checklist

- [ ] Environment validation
- [ ] Laravel installation
- [ ] MySQL database setup
- [ ] Environment configuration
- [ ] Initial migrations
- [ ] Frontend dependencies
- [ ] Git initialization
- [ ] Project documentation
- [ ] Initial testing
- [ ] Initial commit

## Batch 1.2 Checklist

- [x] Identity database design
- [x] Schools migration
- [x] Users migration
- [x] UserRole enum
- [x] School model
- [x] User model
- [x] School query scope
- [x] Account status middleware
- [x] Role middleware
- [x] User policy
- [x] Model factories
- [x] Identity automated testing
- [x] Initial school setup command
- [x] Initial administrator account
- [x] Database schema documentation

## Batch 1.4 Checklist

- [x] Centralized navigation configuration
- [x] Reusable SVG icon component
- [x] Global Alpine.js application state
- [x] Base application layout
- [x] Staff layout
- [x] Student layout
- [x] Role-based sidebar
- [x] Collapsible sidebar
- [x] Responsive sidebar drawer
- [x] Topbar and profile dropdown
- [x] Global light and dark mode
- [x] Reusable UI components
- [x] Flash notifications
- [x] Confirmation dialog component
- [x] Dashboard foundation
- [x] Layout automated testing
- [x] Manual browser testing

## Batch 1.5 Checklist

- [x] School context middleware
- [x] Protected route integration
- [x] Inactive account session enforcement
- [x] Testing database safety guard
- [x] Dedicated MySQL testing database
- [x] Dedicated MySQL testing account
- [x] Separate PHPUnit configurations
- [x] Foundation integration tests
- [x] SQLite test suite
- [x] MySQL test suite
- [x] Session security configuration
- [x] CSRF verification
- [x] Dependency audit reviewed
- [x] Frontend regression testing
- [x] Architecture documentation
- [x] Testing documentation

## Phase 2 - Master Data and Licensing

Status: Completed

- [x] Batch 2.1 - School Settings, Branding and Licensing
- [x] Batch 2.2 - Academic Years and Semesters
- [x] Batch 2.3 - Subjects and Classes
- [x] Batch 2.4 - Teachers and Assignments
- [x] Batch 2.5 - Students and Excel Import
- [x] Batch 2.6 - Master Data Integration and Testing

## Batch 3.1 Checklist

- [ ] Question type enum
- [ ] Question version status enum
- [ ] Question identity migration
- [ ] Question version migration
- [ ] Question option migration
- [ ] Shared stimulus migration
- [ ] Composite foreign key integrity
- [ ] Eloquent models and relationships
- [ ] Master data deletion protection
- [ ] Question bank authorization
- [ ] Draft metadata validation
- [ ] Transactional draft creation
- [ ] Draft metadata update
- [ ] Published metadata protection
- [ ] Admin question bank
- [ ] Teacher question bank
- [ ] Search, filtering and pagination
- [ ] Manual browser testing
- [ ] SQLite automated testing
- [ ] MySQL automated testing

## Batch 3.2 Checklist

- [ ] QuestionCreditMethod enum
- [ ] ObjectiveQuestionService
- [ ] ObjectiveCreditService
- [ ] ObjectiveQuestionController
- [ ] Draft mutation authorization
- [ ] Version ID protection
- [ ] Objective editor Blade partial
- [ ] Alpine.js editor component
- [ ] Single choice editor
- [ ] Multiple choice editor
- [ ] Categorical question editor
- [ ] Matching question editor
- [ ] Dynamic item and target management
- [ ] Answer key validation
- [ ] Credit configuration
- [ ] Participant-style preview
- [ ] Database verification
- [ ] Client-facing UI cleanup
- [ ] Manual testing
- [ ] SQLite automated testing
- [ ] MySQL automated testing
- [ ] Documentation and Git push

## Batch 3.3 Checklist
- [ ] WrittenCreditService and QuestionCreditService
- [ ] WrittenQuestionService and controller
- [ ] Admin and teacher routes
- [ ] Written Blade and Alpine editor
- [ ] Accepted answers and partial credit
- [ ] Case sensitivity and whitespace normalization
- [ ] Essay guidance and dynamic rubric
- [ ] Unified six-type scoring and preview
- [ ] Authorization and version protection
- [ ] SQL and Tinker verification
- [ ] Manual regression and UI review
- [ ] SQLite and MySQL automated testing
- [ ] Documentation and Git push

## Batch 3.4 - Rich Text and Question Media

Status: Completed

- [x] Rich content schema and private media model
- [x] Safe restricted markup parser and renderer
- [x] Rich format editor and saved-content preview
- [x] Private image upload and delivery
- [x] Shared immutable stimulus snapshots
- [x] Six-type editor compatibility and scoring preservation
- [x] Version protection and rich-field conflict detection
- [x] SQLite and MySQL testing
- [x] Manual and frontend regression
- [x] Documentation and Git push

## Batch 3.5 - Excel and Word Question Import
- [ ] Structured XLSX and DOCX templates
- [ ] Secure bounded OOXML parser
- [ ] Six-type existing editor validation
- [ ] Rich markup and embedded images
- [ ] Shared stimulus import
- [ ] Encrypted session-bound preview
- [ ] All-or-nothing DB commit and media compensation
- [ ] Replay protection and import history
- [ ] Admin and teacher routes and views
- [ ] SQL and manual verification
- [ ] 25 new tests SQLite and MySQL
- [ ] Full 280 tests SQLite and MySQL
- [ ] Documentation and Git push

Batch 3.6 - Question Bank Integration and Testing
- [ ] Publication/revision lifecycle
- [ ] Draft concurrency tokens and historical media
- [ ] Six-type integration and import regression
- [ ] SQLite/MySQL 305 tests each
- [ ] Manual QA and UI review
- [ ] Documentation and Git push
- [ ] Phase 3 milestone tag

Batch 4.1 - Exam Period and Exam Foundation
- [ ] Period model, migration and CRUD/archive
- [ ] Exam package and versioned metadata
- [ ] Composite FK and school isolation
- [ ] Revision protection and role guard
- [ ] 11 admin routes and navigation
- [ ] 25 new tests on SQLite and MySQL
- [ ] Full regression 330 tests each
- [ ] Manual QA (pending until performed)
- [ ] Documentation and Git push

## Batch 4.2 - Exam Package Configuration
- [ ] ExamConfigurationTest: 25 SQLite tests passed
- [ ] ExamConfigurationTest: 25 MySQL tests passed
- [ ] ExamFoundationTest regression: 25 passed
- [ ] Full SQLite: 355 passed
- [ ] Full MySQL: 355 passed
- [ ] SQL cross-school/year verification
- [ ] Frontend build
- [ ] Manual QA Batch 4.2 (mark only if actually performed)
- [ ] Documentation and Git push

## Batch 4.3 - Question Assignment & Exam Versioning

- [ ] Version-scoped assignment migration and model
- [ ] Published question catalog with search, type filter and pagination
- [ ] Bulk and random selection
- [ ] Ordering, individual weight and composition warnings
- [ ] Published question pinning and historical version preservation
- [ ] Shared revision guard and transactional replacement
- [ ] 25 new tests passed on SQLite and MySQL
- [ ] 380 total tests passed on SQLite and MySQL
- [ ] Documentation and Git push

## Batch 4.4 - Practice Mode
- [ ] Practice configuration migration and model
- [ ] Mandatory practice duration and instructions
- [ ] Separate published practice question assignment
- [ ] Two-way practice/main overlap protection
- [ ] Admin catalog/filter/random/ordering UI
- [ ] Shared revision guard and version pinning
- [ ] Practice settings and question list persisted atomically
- [ ] 25 new tests on SQLite and MySQL
- [ ] 405 cumulative tests on SQLite and MySQL
- [ ] SQL and security audit
- [ ] Documentation and Git push

## Batch 4.5 - Multi-Exam Sessions & Enrollment

- [ ] Session migration/models
- [ ] Ordered multi-exam draft plans
- [ ] Local timezone and UTC schedule validation
- [ ] All-students and selected-students enrollment
- [ ] Assigned supervisors
- [ ] Conflict and stale revision protection
- [ ] Token issuance, rotation and invalidation
- [ ] Draft cancellation
- [ ] Admin UI/navigation
- [ ] 25 new tests and 430 total tests on both databases
- [ ] SQL and security review
- [ ] Documentation / Git push

## Batch 4.6 — Exam Management Integration & Testing
- [ ] Exam publication and canonical readiness validation
- [ ] Version revision and read-only history
- [ ] Exact published session scheduling and roster revalidation
- [ ] License coverage and frozen scheduled plan
- [ ] Token invalidation/rotation and safe cancellation
- [ ] 25 additional tests and 455 cumulative tests on both databases
- [ ] SQL, security review, documentation, Git commit/push and tag

## Batch 5.1 — Student Exam Admission & Browser Binding
- Implementation: student session list/detail, token admission, browser session binding, preparation instructions, UTC and runtime eligibility checks, throttle, tenant isolation.
- Automated tests: record actual SQLite/MySQL results after Step 15 (target 480 each).
- Manual QA: pending unless Step 12 completed. Previous pending: 3.6, 4.1–4.6.
- Known limits: no attempt/answers/timer, no transfer/recovery endpoint yet, no hardware identification, manual token rotation only, no production load validation.
- Next: Batch 5.2 — Exam Attempt Foundation & Controlled Recovery.

## Batch 5.2 — Exam Attempt Foundation & Controlled Recovery
- Implementation: exact attempt identity and version pin, sequential resolver, idempotent preparation, student/staff recovery request and decision, audit and old-browser revocation, runtime pre-attempt eligibility and school isolation.
- Automated tests: record actual SQLite/MySQL results after Step 15 (target 505 each).
- Manual QA: pending unless Step 12 completed. Prior backlog: 3.6, 4.1–4.6, 5.1 pending.
- Known limits: no actual start/timer/questions/answers/submit, recovery only pre-attempt, no physical device identity, no load validation. Token rotation remains manual.
- Next: Batch 5.3 — Practice Engine & Server-Side Timer.

## Batch 5.3 — Practice Engine & Server-Side Timer
Implementation: mandatory practice, authoritative deadline, six-type question delivery, explicit answer save, revision/rollback, manual and timeout completion, authorized media, active practice recovery, isolation. Automated tests: record actual results, target 530 each. Manual QA: pending unless actually completed. Known limitations: no main timer/UI, no autosave, no scheduler-driven finalizer, no anti-cheat or scoring. Next: Batch 5.4 — Six-Type Exam Interface & Question Randomization.

## Batch 5.4 — Six-Type Exam Interface & Question Randomization
Implementation: mandatory practice gate, main server timer, pinned per-attempt question/option snapshot, six-type safe rendering, manual save, free/sequential navigation foundation, scoped media, deadline protection, active main recovery. Automated tests: record actual counts, target 555 each. Manual QA: pending unless performed. Limitations: no autosave, retry/idempotency key, ragu-ragu, anti-cheat, final submission/auto-submit or IRT; full production policy and load QA pending. Next: Batch 5.5 — Answer Autosave, Navigation & Recovery.

## Batch 5.5 — Answer Autosave, Navigation & Recovery
Implementation: JSON sync, receipt idempotency, global revision, serialized autosave/debounce, ACK indicators, capped retry, review flag, save-and-navigate atomic, confirmed position/answer recovery, preserved browser grant and timer. Automated tests: record actual counts, target 580 per database, 7 Node mock tests separately. Manual QA: pending unless performed. Limitations: no durable unconfirmed offline drafts, no production capacity claim, no anti-cheat or final submission yet. Next: Batch 5.6 — Anti-Cheat, Fullscreen & Device Control.

## Batch 5.6 — Anti-Cheat, Fullscreen & Device Control
Implementation: security gate, server reports, dedup, tolerance, blocked access, scoped staff audit/unblock, browser recovery preserves block. Regression target 605 PHPUnit on each DB and 13 JS tests. Manual QA: pending unless performed. Next Batch 5.7 — Submission, Auto-Submit & Multi-Exam Progression. Do not use real exams until integration, finalization, manual QA and load/security tests complete.

## Batch 5.7 — Submission, Auto-Submit & Multi-Exam Progression

Implementation and automated testing completed: 630 PHPUnit tests SQLite, 630 PHPUnit tests MySQL and 18 JavaScript tests (record only after actual pass). Manual QA Batch 3.6, 4.1–4.6 and 5.1–5.7 remains pending unless explicitly executed and documented. Next: Batch 5.8 — Exam Engine Integration & Testing.

## Batch 5.8 — Exam Engine Integration & Testing

Implementation and automated testing complete (record only actual results): 655 PHPUnit SQLite, 655 PHPUnit MySQL, 18 JavaScript tests. Active attempt continuity, historical validation, finalizer hardening, integrity audit and end-to-end integration delivered. No migrations or web routes added. Manual QA Batch 3.6, 4.1–4.6 and 5.1–5.8 remains pending unless explicitly executed. Milestone v0.5.0-exam-engine marks implementation, not production readiness. Next: Phase 6 — Monitoring & Scoring, Batch 6.1.

## Batch 6.1 — Exam Monitoring Dashboard & Participant Progress

Implementation and automated testing complete (record only actual results): 680 PHPUnit SQLite, 680 PHPUnit MySQL, 23 JavaScript tests. Scheduled session monitoring, scoped Admin/Supervisor access, roster progress, status, timer snapshot, recorded activity, participant detail, security/recovery history and read-only polling delivered. No migration or Exam Engine mutation. Manual QA remains PENDING unless explicitly performed. Next: Batch 6.2 — Connection Monitoring & Supervisor Actions.

## Batch 6.2 — Connection Monitoring & Supervisor Actions

Batch 6.2 implementation and automated testing: record actual SQLite/MySQL/JS counts. Heartbeat and connection metadata, staff block/unblock, time extension ledger and effective deadline, audit integration. Manual QA pending unless performed. Next Batch 6.3 — Answer Evaluation Engine & Partial Credit.

## Finalisasi setup MCP dan QA setelah Batch 6.2

- Setup MCP dan landasan QA selesai. Antigravity dipakai sebagai editor kode dan Codex sebagai agen eksekusi QA.
- Laravel Boost MCP dan Playwright MCP terhubung. Batas tool yang teramati dan alternatif terminal tercatat di [QA Automation](QA_AUTOMATION.md#batas-laravel-boost-pada-uji-koneksi).
- Regresi pascainstalasi **PASS**. SQLite dan MySQL masing-masing meluluskan 705 tes dengan 5.834 assertion, dan JavaScript meluluskan 28 tes. Hasil MySQL yang dipakai berasal dari eksekusi langsung PHPUnit dengan exit code 0.
- Sebanyak 122 kasus [QA Backlog](QA_BACKLOG.md) berstatus **PENDING**. Gap dokumentasi tetap terbuka.
- Lingkungan E2E khusus dan Playwright Test tetap **PENDING** untuk tahap final QA.
- Batch 6.3 — Answer Evaluation Engine & Partial Credit siap dilanjutkan sebagai batch pengembangan berikutnya.

## Batch 6.4 — Manual Essay Grading

Status: Completed (implementation and automated testing).

- [x] Essay grading database migration
- [x] Assignment-based authorization
- [x] Manual essay grading service
- [x] Rubric and point validation
- [x] Grading revision protection
- [x] Correction audit trail
- [x] Admin and teacher grading dashboard
- [x] Question and answer preview
- [x] Private media protection
- [x] Grading completion status
- [x] School isolation
- [x] SQLite regression: 748 tests passed
- [x] MySQL regression: 748 tests passed
- [x] JavaScript regression: 28 tests passed
- [x] Frontend production build
- [ ] Manual browser QA — deferred
- [ ] Production concurrency and load testing — deferred

Automated test results confirmed by the developer.

Next: Batch 6.5 — Regular Scoring Engine.

## Batch 6.5 — Regular Scoring Engine

- [x] Strategy interface and three regular weight modes
- [x] Pinned snapshot, partial credit and manual essay integration
- [x] Exact aggregation and validation
- [x] Calculation revision ledger, idempotency and regrade recalculation
- [x] Scheduler, scoped internal CLI and transaction protection
- [x] Database migration and documentation
- SQLite targeted: [actual count / exit code]
- MySQL targeted: [actual count / exit code]
- SQLite full: [actual count / assertions / exit code]
- MySQL full: [actual count / assertions / exit code]
- JavaScript: [actual count / exit code]
- Frontend build: [actual result]
- Manual QA, real concurrency and production load: PENDING
- Next: Batch 6.6 — Scoring Cohort & Cross-Session Aggregation.

## Batch 6.7 — Item Analysis & Empirical Difficulty

- READY cohort integration and strict matrix validation
- Full/partial/zero nonblank/blank counts, mean credit and empirical difficulty
- Population SD and corrected item-rest correlation with undefined states
- Six question types, manual grading and regrade fingerprint integration
- Internal read-only analysis and summary CLI, no score writes
- No new migration, dependency, scheduler, web route or UI
- Automated results: record actual SQLite/MySQL/JS counts and build status
- Manual QA, durable run, concurrency/load, statistical adequacy and client approval: PENDING


## Batch 6.8 — VN/IRT Research & Algorithm Validation

- [x] Client requirement and research evidence reviewed
- [x] 1PL, 2PL, PCM, GPCM and empirical scoring compared
- [x] Empirical candidate and quality gates documented
- [x] Synthetic research lab executed (record actual local result)
- [ ] Operational scoring method and scaling approved
- [ ] Real-data psychometric calibration and validation
- [ ] Production activation and final QA

See [Scoring Method Research](SCORING_METHOD_RESEARCH.md).
No runtime, schema, UI or dependency changes. Existing regression baseline: 817 PHP tests per database and 28 JS tests, confirmed in Batch 6.7; not rerun in this research-only batch.

## Batch 6.12 — Monitoring & Scoring Integration & Finalization

- Phase 6 implementation milestone; no production readiness claim.
- Read-only structural diagnostic and deferred automated contract tests.
- Structural smoke check: record actual output and exit code, or PENDING.
- All unexecuted automated, acceptance, regression and manual QA remain PENDING.
- See [Phase 6 QA handoff](PHASE_6_QA_HANDOFF.md).
- ERBS-v1 research only; official method/scale approval remains pending.

## Batch 7.2 — Answer & Item Analysis Reporting
- Read-only aggregate report using READY cohort.
- Admin-only, school scoped; no individual responses or score writes.
- Advanced item statistics presentation pending exact Batch 6.7 contract inspection.
- Client approval, automated/functional/regression/browser QA: PENDING.
- Next: Batch 7.3 — Excel Report Export.

## Batch 7.3 — Excel Report Export
Implementation completed; official result and descriptive analysis XLSX export reuse existing scoped report services. Full dataset, explicit string cells, numeric formats, private temporary file. Runtime export, authorization, concurrency, cleanup and regression QA PENDING. Next: Batch 7.4 — Exam Participant Card Printing.

### Batch 7.4 — Exam Participant Card Printing
- Admin-only session roster card printing, individual and bulk.
- Browser A4 print; no credentials, no admission or scoring changes.
- QA scenarios R74-01–R74-18 PENDING until evidence.
- Client card format and timezone confirmation pending.

### Batch 7.5 — Dashboard Analytics
- Admin-only school-scoped read-only analytics, existing dashboard integration.
- Master data and session/attempt counts; publication count distinct by exam version.
- No scoring, schema, route, or dependency changes.
- Operational counts across all recorded periods; not a transactional audit snapshot.
- Full automated, regression, security, performance, and browser QA: PENDING (R75-01–18).

## Batch 7.6 — Final System Settings
- Added Admin configuration navigation hub using existing protected routes.
- Preserved school settings, branding, license ownership and per-exam configuration.
- Added configuration ownership inventory and 16 pending QA scenarios.
- Lightweight checks: record actual terminal results here.
- Full QA, security, regression and UAT: PENDING Phase 8.

## Batch 7.7 — UI/UX Refinement
- Unified Admin report and analysis views with existing staff layout.
- Preserved report scope, pagination, export and existing services.
- Removed obsolete teacher dashboard placeholders without duplicate navigation.
- Full visual, accessibility, runtime and regression QA remains PENDING for Phase 8.
- Named report selectors and full UI audit remain follow-up items.

## Batch 7.8 — Reporting & Finishing Integration
- Added local/testing-only metadata diagnostic `cbt:inspect-reporting-finishing`.
- Added `docs/PHASE_7_INTEGRATION.md` with integration boundaries and release blockers.
- Phase 7 implementation complete after commit and final checklist; not production approved.
- R78-01–R78-18 PENDING; all prior unexecuted QA remains PENDING.
- Next: Phase 8.1 QA Documentation Consolidation & Test Environment Readiness.

## Known Issues

None recorded yet.

## Pending Decisions

- VN/IRT mathematical model
- Final score scaling
- Production infrastructure
- Commercial product branding


Manual QA pending from Batch 3.6, 4.1, 4.2, 4.3, 4.4. Batch 4.5 manual QA: pending until actually performed. Do not record manual passed unless observed. Next: Batch 4.6 - Exam Management Integration & Testing (exam publication, revision, scheduling activation gate, final phase QA).


## Next Batch
Phase 4 implementation milestone after automated verification. Manual QA Batch 3.6 and 4.1–4.5 remains pending; Batch 4.6 pending unless actually tested. Not production ready. Next: Phase 5 — Exam Engine, starting with Student Exam Admission & Attempt Foundation.

## Testing Baseline

- SQLite: 157 automated tests passed
- MySQL: 157 automated tests passed
- MySQL quota concurrency smoke test: Passed

## Milestone

v0.2.0-master-data
