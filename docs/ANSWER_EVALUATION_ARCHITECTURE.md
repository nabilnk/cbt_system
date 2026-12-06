# Answer Evaluation Architecture

## Scope

Phase 6 Batch 6.3 integrates existing question credit services
with submitted main examination attempts.

## Evaluation Lifecycle

- NULL: evaluation has not been initiated.
- pending: terminal main attempt awaiting evaluation.
- automatic_completed: automatic evaluation completed.
- failed: evaluation requires investigation.

Automatic completion does not imply that essays have been graded.

## Question Evaluation

- evaluated: normalized credit is available.
- pending_manual: essay requires manual grading.
- NULL: question evaluation has not been performed.

## Credit Rules

Existing QuestionCreditService algorithms remain authoritative.

Automatic question types:

- Single choice
- Multiple choice
- Categorical
- Matching
- Short answer

Essay questions remain pending manual grading.

Credit is stored using decimal(12,10).

## Data Integrity

- Pinned question versions remain authoritative.
- Original answers and saved_at remain unchanged.
- Option ordering does not affect evaluation.
- Practice answers are excluded.
- Historical terminal attempts with NULL evaluation status are excluded.
- Completed evaluation results are not overwritten.
- School isolation is enforced.
- Evaluation attributes are hidden from generic model serialization.

## Transaction Boundary

Submission marks the attempt pending within the existing
submission transaction.

Evaluation runs in a separate transaction.

Lock order:

1. School
2. Exam attempt
3. Attempt questions

All question results and attempt evaluation completion are
persisted atomically.

Evaluation failure must not roll back a successful submission.

## Scheduler

Command:

    php artisan cbt:evaluate-exams

Frequency: every minute.

Overlap protection: 10 minutes.

Deployment requires a running Laravel scheduler.

## Controlled Retry

    php artisan cbt:evaluate-exams --retry-failed --school=ID --attempt=ID

Investigate the failure before retrying.

Completed attempts cannot be evaluated again.

## Privacy

No answer keys, normalized credits, scoring configuration,
SQL bindings or private answer content may be exposed
through student-facing payloads or worker output.

## Future Scope

Manual essay grading, weighted aggregation, IRT,
VN conversion and result publication are not implemented
in Batch 6.3.

## Verification

Record actual SQLite, MySQL and JavaScript test results.

Concurrent multi-process execution and production-scale
performance require additional verification.

Manual and browser QA remain pending until executed
under the project QA automation workflow.