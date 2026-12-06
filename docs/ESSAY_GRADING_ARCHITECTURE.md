# Essay Grading Architecture — Batch 6.4

## Eligibility and authorization

Only submitted main attempts with completed automatic evaluation and ended scheduled sessions are eligible. Active school administrators may grade within their school. Active teachers require an active assignment matching the exam subject, period academic year, semester, and the participant's historical roster class. Supervision alone is not sufficient. Historical attempts with NULL evaluation status are excluded. All reads and writes share the same scope; writes recheck under the school lock.

## Rubric and state

Use the pinned published question version and existing QuestionCreditService::gradeEssay. Require integer points for every criterion; empty answers require zero points. Pending manual essays become evaluated with decimal(12,10) credit and a UTC timestamp. The attempt's automatic_completed status remains unchanged. Grading completion is derived from essay counts, not from automatic completion. No aggregate grade, publication, VN/IRT or practice grading.

## Audit and concurrency

exam_essay_grades stores immutable application-level revisions, awarded points, normalized credit, actor, optional initial note or mandatory regrade reason, and UTC timestamp. Revision 0 means no prior grade. Stale submissions fail with 409. No-op regrades are rejected. The school, attempt and question locks follow the evaluator order. Ledger insert and per-question projection update are atomic. Original answer, saved_at, updated_at, flags, main revision, deadlines and objective evaluation remain unchanged. The latest revision is checked against the current projection. The UI shows ten recent revisions; the full ledger is retained. This is an application audit trail, not cryptographic tamper-proof storage.

## Privacy

Staff-only routes use existing auth, school context, active account, role, no-cache and CSRF protections. Private media is scoped to eligible attempt and pinned essay version. No student result exposure. No internal scoring terminology in client UI. No raw answer copied into the ledger.

## Deferred

Full browser QA, actual multi-process concurrency, scale/load, complete history integrity audit, and policy confirmation with the client remain pending. Regular scoring and later result publication are separate batches.

Batch 6.5 consumes the latest valid essay ledger revision. Regrade is detected by its new ledger ID, including changes within the same second. Prior regular calculation rows remain historical until a fresh revision is calculated. No score publication is performed by grading.