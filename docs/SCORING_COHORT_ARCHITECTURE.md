# Scoring Cohort Architecture — Batch 6.6

Cohort key: school, period, package, exact published version, planned revision.
No cross-version equating. All scheduled sessions of the exact version are included.
Draft plans block readiness; cancelled plans are excluded. READY is point-in-time,
not final closure or calibration approval. A later session or regrade changes the manifest.

Internal read-only transaction under the school lock. Scope and pinned snapshot validation,
unique roster membership, explicit not-started exclusion, waiting completion/evaluation/manual
states. Invalid references fail closed. Blank submitted responses remain zero-credit cells
when appropriate; absent students do not become response rows. No automatic disqualification.

Canonical order: session ID, question version ID, student ID. Decimal credits, blank flag,
essay grade ID and revision. SHA-256 fingerprint detects changed input, not cryptographic
proof against DB writers. No raw answer text, answer keys or rubric in manifest.
No HTTP exposure, no scheduler, no score writes, no new migration. CLI summary only.

Guard: 100 related sessions, 2000 roster rows, 200000 roster-by-item cells; reject oversize.
No capacity guarantee. Future batch must validate streaming/durable snapshots and concurrency.
Freeze/approval, immutable scoring run, late-session/regrade invalidation, exclusion policy,
category mapping, statistical adequacy, client confirmation and final publication remain pending.