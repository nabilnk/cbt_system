# Phase 6 QA handoff

Implementation milestone only. All cases below PENDING until actual evidence is recorded. Existing QA backlog remains authoritative for earlier phases; do not delete or mark it passed.

| ID | Scope | Acceptance evidence required | Status |
|---|---|---|---|
| P6-01 | Monitoring | Admin own school; assigned supervisor only; no answer keys; read-only polling | PENDING |
| P6-02 | Heartbeat | Offline/stale/reconnect; no false cheating classification | PENDING |
| P6-03 | Supervisor | Block/unblock and time extension; audit; limits; concurrent submission | PENDING |
| P6-04 | Finalizer | Deadline and idempotent terminal transition; worker retry | PENDING |
| P6-05 | Evaluation | Five automatic types; essay pending; blank and partial credit; pinned versions | PENDING |
| P6-06 | Evaluation failure | Submission preserved; atomic evaluation; controlled retry | PENDING |
| P6-07 | Essay | Assignment authorization, rubric, revision conflict, regrade audit | PENDING |
| P6-08 | Regular | Equal/type/individual weighting; exact rounding; idempotency; regrade revision | PENDING |
| P6-09 | Cohort | All matching sessions; separate school/period/package/version/revision; no practice | PENDING |
| P6-10 | Cohort readiness | Draft blocks; cancelled/no-main excluded; invalid duplicate fails closed | PENDING |
| P6-11 | Item analysis | Full/partial/blank counts, mean, difficulty, SD, undefined correlation | PENDING |
| P6-12 | Research | ERBS-v1 synthetic fixtures; alpha=1; no forced mean 50; invalid matrix rejected | PENDING |
| P6-13 | Research isolation | Local/testing only; no schedule; no official score write; stale input/idempotency | PENDING |
| P6-14 | Publication | READY regular only; admin authorization; fresh preview; atomic snapshots | PENDING |
| P6-15 | Student results | Own result only; unpublished/stale/disabled show_result denied; no internals | PENDING |
| P6-16 | Recalculation | Whole cohort; unchanged idempotency; rollback on failure | PENDING |
| P6-17 | Republication | Previous ID and reason required; old snapshots immutable; concurrent retry | PENDING |
| P6-18 | History | School-scoped admin; previous scores preserved; no student access | PENDING |
| P6-19 | Integration | Submit → finalize → evaluate → grade → calculate → publish → student → regrade → stale → republish | PENDING |
| P6-20 | Security | Cross-school IDs; role changes; CSRF; private media; no raw answer leakage | PENDING |
| P6-21 | Operations | Scheduler overlap, lock order, rollback, worker restart, MySQL concurrency | PENDING |
| P6-22 | Performance | 500 participant scenario; monitoring and publication latency; no production claim | PENDING |
| P6-23 | Regression | Full SQLite and MySQL suites, Node tests, Vite build | PENDING |
| P6-24 | Structural | MonitoringScoringContractTest; command/schema/route checks | PENDING |

## Execution protocol

Use Codex with Laravel Boost MCP for source and runtime inspection and Playwright MCP for browser QA. Verify connected tools and dedicated test database before executing. Use synthetic fixtures only. Never run destructive migrations, test workers or browser actions on production. Record exact commit, database driver, command, exit code, actual counts, assertions, and evidence paths. For browser cases record role, steps, expected/actual, screenshot where useful, and defect ID. Do not treat MCP connectivity as test success. If a tool is unavailable, record blocker and use verified local CLI where appropriate.

Commands for final QA (not now): php artisan test --filter=MonitoringScoringContractTest; php artisan test --filter=test_publication; php artisan test --filter=test_result_history; full PHP suite on each configured isolated database; node --test; npm run build. Confirm actual database identity using existing testing configuration before any RefreshDatabase test. No assumed test totals. Include all prior batches and QA backlog.

## Release gates

Client approval of publication/republication policies and scoring scale; official VN formula or approved alternative; psychometric validation if IRT is required; real concurrency/load, security and UAT; all critical defects resolved. Research-only ERBS-v1 remains disabled for official scoring. No production readiness declaration.