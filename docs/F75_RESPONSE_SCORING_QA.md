# F.7.5 QA handoff
Status semua PENDING sampai evidence aktual.
- F75-01 unit bounds, partial, ties, rounding, malformed matrix, exact arithmetic max size.
- F75-02 golden matrix 10x5, independent rational oracle, order invariance, blank, all zero/full, N=1.
- F75-03 multi-session same form, distinct school/period/package/version, duplicate participant rejected.
- F75-04 waiting session/evaluation/manual, absent/practice excluded, no eligible rejected.
- F75-05 immutable run, idempotent recalc, transaction rollback, corrupted snapshot rejected.
- F75-06 publish fingerprint mismatch, no auto publish, revision reason and old history.
- F75-07 stale after essay correction or cohort change; latest result only.
- F75-08 report, Excel, student detail equal exact score; show_result, ownership, tenant, fresh actor, cache.
- F75-09 regular existing history and fingerprint unchanged; no fallback; research stays isolated.
- F75-10 MySQL migration FK/nullable and rollback guard, concurrent recalc/publish/grade/roster.
- F75-11 performance at cohort cap, browser E2E, client acceptance of scale and descriptive limitations.
- F75-12 inspect F.7.4 practice skip and eligibility regression, no internal UI copy.
Release gate: all critical cases PASS, no open P0/P1, evidence recorded. Phase 8 HOLD until F.8.