# Monitoring & Scoring Architecture

## Batch 6.1 — Read-only Exam Monitoring

The monitoring service is scoped to the scheduled session roster and school. Admin sees own-school sessions; a teacher only sees sessions with that teacher as a scheduled supervisor. Participant details require roster membership. Staff-only routes return explicit metadata; no answer payload, correct option, scoring configuration, token, browser hash or receipt fingerprint is exposed. Polling is read-only, private/no-store, single-flight and paused while hidden. Initial cadence 15s, request timeout 12s, transient backoff 30s, 50 participants per page. Whole-roster summary is separate from page rows. Activity timestamps are recorded server events, including staff/worker updates, not connection status. Due means deadline reached but not yet terminal; blocked history does not mark terminal attempts currently blocked. Session completion requires all exams terminal. Closed incomplete is not an automatic absence or invalidation. Monitoring is advisory; queries are not a globally consistent transaction and never repair/finalize state. Existing security history/unblock workflow remains. No schema change. Heartbeat and additional supervisor actions are deferred to 6.2; scoring implementation follows later batches. 500-participant load and actual browser QA are pending.

## Batch 6.2 — Connection Monitoring & Supervisor Actions

Heartbeat every 20s best effort, stale after 75s; signal only, no automatic penalty. Latest heartbeat binding must equal current grant. Staff monitoring remains scoped, metadata-only. Admin/assigned supervisor may manually block and extend active main within policy; existing unblock retained.

Batch 6.5 adds internal regular score calculation from completed evaluation and manual essay grading. See REGULAR_SCORING_ARCHITECTURE.md. No change to monitoring or student-visible result publication.

## Batch 6.10 — Result Publication

Admin-scoped explicit first publication of regular-v1 only. READY cross-session cohort, pinned version, current validated regular ledger, expected fingerprint, school-first lock, atomic immutable publication and result rows. No ERBS/IRT publication or fallback. Student reads own published score only when show_result permits and current cohort/ledger still matches. No automatic publication, no overwrite. Stale results withheld pending review. Revision/withdrawal workflow deferred to 6.11. Full-cohort read cost, concurrency, UI integration, client policy approval and final browser QA remain pending until verified.

## Batch 6.12 — Integration boundary

Existing monitoring, evaluation, regular scoring, cohort, research and publication services remain authoritative. Internal local/testing structural inspection checks command, schedule, schema and route registration without mutating data. It does not validate authorization, scoring accuracy, concurrency or end-to-end behavior. No new scheduler, web route, migration or production scoring method.