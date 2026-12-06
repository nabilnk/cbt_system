# Exam Engine Architecture

## Batch 5.1 — Student Admission

Student admission is a separate server-authorized session grant, not an attempt. The portal projects scheduled participant-specific session metadata only. All times are stored/compared in UTC; the session timezone is used for display. Misconfigured app timezone fails closed. New admission checks active actor/school, exact enrolled participant, schedule/token half-open windows, license covering session end, current class, active assigned supervisor availability, published pinned exam versions/revisions and enough remaining time for all practice and exams. Admission uses the existing school lock and unique grant; HMAC of Laravel session ID binds it to the browser session. Token rotation/expiry does not revoke a valid grant for the same browser session. A new browser is denied; approved audited recovery/transfer and ongoing attempt policies are required before enabling starts. UA and fullscreen/online indicators are not trustworthy physical device verification. No question content or scoring keys are exposed. No attempt, timer, practice, response persistence, fullscreen enforcement, submission or automatic token rotation in this batch.

## Batch 5.2 — Attempt Foundation and Controlled Recovery
A unique attempt references the exact session exam version and admission identity. The server resolves the first unfinished exam in schedule order; gaps and unexpected later attempts are rejected. Prepare is idempotent, under the same school lock as grant validation. Only prepared is written in this batch; prepared_at is not a start time. No timer, practice questions, answer persistence or submission. Recovery tickets originate from the authenticated target browser; staff must verify identity and reference and give a reason. Same-school admin or assigned active supervisor may approve/reject. A valid approval atomically changes the existing grant HMAC, records decision and supersedes competing pending tickets, preserving attempts and original admission time. Recovery is limited to before an attempt starts; future ongoing recovery must preserve clocks and answers. Token rotation/expiry does not revoke existing authorized grant. No hardware identity claims; same-cookie tabs cannot be distinguished. UTC contract and tenant isolation remain. Manual, concurrent browser and load QA pending unless executed.

## Batch 5.3 — Practice Engine & Server-Side Timer
Prepared attempts start practice using UTC server time and pinned scheduled duration. Deadline is exclusive; retries do not reset it. Practice answers are isolated and explicitly saved with a shared revision. Only safe question projection and authorized private media are exposed. Completion stores manual/timeout reason and effective timestamp; practice_completed does not submit the main exam. Browser recovery transfers only the existing admission binding; timers and answers persist. The browser countdown is advisory. If offline, logical timeout blocks writes immediately; persisted completion needs finish while session is open. Main start/timer, background finalizer, autosave, anti-cheat, submission and scoring remain later batches.

## Batch 5.4 — Six-Type Exam Interface & Question Randomization
Main start is a confirmed POST on the current practice_completed attempt. The same school-locked transaction creates one immutable order snapshot per pinned main question and establishes independent UTC start/deadline. Shuffle questions and items/targets according to published flags; stable option identities and pinned version/weights are preserved. Single-question safe projection, scoped private media and explicit manual save use a global main revision. Free navigation permits GET selection; sequential permits only current position and advances atomically on save-next. Last saved position is restored. Recovery changes only grant binding. Deadline rejects writes and question/media delivery; finalizer/submission remain later. No scoring, autosave, retry keys, review flags or anti-cheat yet. No claim of production readiness.

## Batch 5.5 — Answer Autosave, Navigation & Recovery
Main sync is an authorized, CSRF-protected POST with a UUIDv4 idempotency key and global revision. Under existing school lock, validate current attempt and exclusive deadline, normalize answer, save answer/review flag and destination position, increment revision and commit receipt atomically. Identical authorized retry before deadline returns original acknowledgement plus current revision; changed payload or stale new request fails. Old browser is denied before receipt lookup. Existing manual route remains compatible. Alpine serializes one inflight payload, debounces edits 600 ms, retries unknown outcomes with same body (12s fetch timeout, capped backoff), waits for ACK before navigation. No persistent client answer storage. Resume only confirmed state. GET is read-only; free go persists destination, sequential next only. Scoring/submission/violation features remain deferred. Active eligibility and load/retention policy still require production review.

## Batch 5.6 — Anti-Cheat, Fullscreen & Device Control
Main exam fullscreen/visibility UI gate, report queue, deduplicated server event log, per-published-package tolerance, server-side access blocking, scoped staff unblock, security epoch and main_revision, browser binding retained. Block is separate from in_progress; deadline and confirmed answers remain. Existing recovery transfers grant but preserves block. No client event is proof of intent; no browser can fully detect/prevent cheating. No auto-submit yet.

## Batch 5.7 — Submission, Auto-Submit & Multi-Exam Progression

Submission uses a separate bound completion context for terminal state/status only. Flexible, minimum and blocking rules use published configuration and server time. Manual submission requires current revision and no active block. At deadline auto-submit preserves confirmed snapshots, answers, flags, receipts and security history, records the original deadline and increments revision. The scheduled command finalizes due active main or practice attempts using the existing school transaction lock. It never fabricates attempts for absent/not-started students. Progress skips terminal attempts and requires the existing preparation and practice for the next exam. GET completion is read-only. Local scheduler must run separately; deployment monitoring remains required.

## Batch 5.8 — Exam Engine Integration & Testing

Started attempt continuity applies from valid practice start through main submission of the same pinned attempt; new admission, preparation before practice, and the next exam still require full eligibility. The continuity resolver checks ordered attempts and existing clocks under the school lock, retaining tenant, account, binding, schedule, roster snapshot, published configuration and security checks. Historical question validation is limited to published references during main snapshot creation. Worker rejects missing deadline and structurally invalid main snapshot; it remains independent of the student browser. The read-only audit command reports attempt reference, sequence, clock, response shape, snapshot, receipt and security consistency plus due backlog. It never repairs data or exposes answer/key material. Run audits outside exam hours. Phase 5 is an implementation milestone; manual browser QA and production load/operational testing remain required.

## Batch 6.1 — Monitoring integration

Read-only monitoring derives state from the existing scheduled roster, pinned versions, attempt lifecycle, clocks, answer aggregates and audit history. No mutation of Exam Engine services, models, scheduler or tables. Staff polling is operational and not a score or integrity authority. Existing security/recovery actions remain independently authorized.

## Batch 6.2 — Connection Monitoring & Supervisor Actions

Main clock = pinned duration + audited extension minutes. Extension keeps answer revision; minimum elapsed unchanged; blocking mode stays blocking. Finalizer uses effective deadline. Staff mutation uses existing school lock. Manual block creates non-counted security event; unblock and recovery preserve answers. Client refreshes deadline via heartbeat, uncertain submit requires status check.

## Answer Evaluation Integration

Main submission marks evaluation pending.

A separate scheduled worker evaluates the pinned
main question snapshot using existing credit services.

Evaluation does not block student progression.

See ANSWER_EVALUATION_ARCHITECTURE.md for details.