# Exam Management Architecture

## Batch 4.1 - Exam Period and Exam Foundation

ExamPeriod groups exams within a school and academic semester. Its dates are local calendar dates, not attempt timestamps. The school/year/semester relationship is protected by composite foreign keys. Codes are unique per school and semester; overlapping periods are allowed. The period calendar identity is immutable. Dates lock after the first exam package. Only empty periods may be archived in Batch 4.1.

ExamPackage stores immutable school, period, subject and creator identity. ExamVersion stores versioned exam metadata. Creating a package creates a single draft version V1. Editing the draft preserves its ID and advances draft_revision. The published state is reserved for a later lifecycle; no publication route exists. A future exam must pin explicit published question version IDs and explicit exam version IDs, never dynamically load the latest draft.

ExamFoundationService validates and serializes all mutations under a school row lock with a fresh administrator authorization check. Period revisions and exam version/revision pairs prevent stale edit overwrites. Period creation and package/version creation are transactional. Admin only until class/session-scoped teacher permissions are implemented. No student access.

Future integration: class targets, rules/weights, question selection, practice, session ordering, enrollment, supervisors, tokens, publication, and participant delivery. VN/IRT method and scale remain separate and subject to confirmation. No exam attempt or actual scoring is implemented in Batch 4.1.

Limitations: master-data deletion is protected at DB constraint level; friendly deletion guards and calendar-change governance need integration. Same-school writes are serialized; real concurrency/load tests remain pending. Archive restoration and nonempty archive lifecycle are not implemented. No manual QA result is inferred from automated tests.