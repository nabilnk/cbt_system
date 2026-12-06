# Item Analysis Architecture — Batch 6.7

Internal descriptive analysis only. Source: schema-1 READY manifest from
ScoringCohortService. Exact school, period, package, published version and
planned revision; no cross-version equating. All matching sessions, not
unweighted averages of session averages. Absent students are not zero rows.
Waiting or invalid data cannot produce partial statistics.

Method: normalized-credit-descriptive-v1. Mean credit = sum of normalized
credits / eligible count; empirical difficulty = 1 - mean credit. Population
SD uses denominator N. Four exclusive buckets: full, partial, zero nonblank,
blank. All six types, including graded essay. Corrected item-rest Pearson
correlation uses unweighted sum of the other main items. Null with explicit
reason for insufficient participants, no rest items or zero variance.
No arbitrary thresholds, no manual difficulty weights, no IRT calibration,
no VN equivalence claim, no production score formula.

Validate matrix membership, aligned columns and decimal credit. Accumulate
integer 10-digit units on 64-bit PHP, centered second pass for variance and
correlation, decimal string outputs. Inherit cohort size limits. No sampling.
No raw answer text, answer keys, student IDs or response matrix in result.
CLI summary only; internal per-item aggregates must not be exposed publicly.

Cohort fingerprint and method/output fingerprint describe a point-in-time
snapshot. Analysis happens after the cohort read transaction; a later regrade
or new session can invalidate it. No permanent freeze, persistent item stats,
scoring run, new migration, scheduler, web route or UI. Before publication,
revalidate under lock and persist immutable run inputs/results. Fingerprints
are change detectors, not signatures. Small cohort inference risk, category
mapping, statistical adequacy, distractor analysis, late sessions, exclusion
policy, production concurrency/load and client approval remain pending.