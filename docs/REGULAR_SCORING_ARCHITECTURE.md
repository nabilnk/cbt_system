# Regular Scoring Architecture — Batch 6.5

## Strategy and precision

Regular-v1 implements equal, by_type and per_question modes from the pinned exam configuration. Equal uses the mean of stored credits. Per-question uses relative snapshot weights. By-type distributes each type's total percentage across its questions; all present types have positive weights, absent types have zero, and total is 100. Credit decimal(12,10) is authoritative. Exact 64-bit integer/rational aggregation rounds only the final 0–100 score half-up to two decimals. Limits: 200 questions, six types, weight_points 1–1000. Scale/rounding policy must be accepted before production. ScoringStrategy is a pure interface; response-based and statistical methods are not implemented here.

## Eligibility and locking

Submitted or auto-submitted main attempts, automatic_completed, pinned scheduled session/version/revision and complete evaluated snapshot only. Revalidate stored answer/credit via existing services without rewriting them. Essay requires latest valid manual grade; blank essay still needs explicit zero. Practice, active attempts, failed/pending/NULL evaluation and response_based are excluded. Historical class activation and license expiration do not rewrite pinned data. Lock school, attempt, then question rows in one transaction. No changes to original answers, flags, timers, attempt state or grade history.

## Ledger and recalculation

exam_regular_scores contains school_id, exam_attempt_id, revision, algorithm, score, input_hash, input_snapshot, essay_grade_watermark and calculated_at. Composite school/attempt FK and unique attempt/revision. Snapshot contains pinned IDs, scoring configuration, credit, weights and essay revision/grade IDs, not raw answers or identity fields. Canonical JSON SHA-256 supports consistency/idempotency, not cryptographic tamper-proofing. Identical input is a no-op. Regrade appends a new score revision; existing rows remain immutable through application service. Pinned config and objective inputs cannot change during recalculation. No public read API. A previous score is historical until fresh inputs are verified; never publish latest row blindly.

## Worker

cbt:score-regular runs every minute after finalizer/evaluator, with withoutOverlapping(10). Sweep candidates have no score or a newer essay grade ID, excluding pending_manual. Targeted CLI verifies latest input/hash and recalculates one scoped attempt. One transaction per attempt, aggregate-only output, failure returns nonzero, no sensitive exception messages. Failed candidates may retry on next tick; no persistent error queue, full-history audit or production throughput guarantee. Scheduler and DB access must be restricted to trusted operators.

## Deferred

Result publication/freshness gate, cross-strategy recalculation and history UI, cohort and response-based methods, reports, real multi-process concurrency, scale/load, browser QA and client acceptance. No VN/IRT formula is invented or exposed to users.