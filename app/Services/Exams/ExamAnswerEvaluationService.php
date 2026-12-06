<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Models\ExamAttempt;
use App\Models\ExamAttemptQuestion;
use App\Models\ExamSession;
use App\Models\School;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

class ExamAnswerEvaluationService
{
    public const COMPLETED = 'completed';
    public const FAILED = 'failed';
    public const SKIPPED = 'skipped';

    public function __construct(
        private readonly MainExamQuestionService $questions,
        private readonly ExamAnswerCreditService $credit,
    ) {
    }

    private function utc(): void
    {
        abort_unless(
            config('app.timezone') === 'UTC'
            && date_default_timezone_get() === 'UTC',
            503,
            'Konfigurasi waktu server belum sesuai.'
        );
    }

    private function lockAttempt(
        int $schoolId,
        int $attemptId
    ): ?ExamAttempt {
        $school = School::query()
            ->lockForUpdate()
            ->find($schoolId);

        if (! $school) {
            return null;
        }

        return ExamAttempt::query()
            ->where('school_id', $schoolId)
            ->lockForUpdate()
            ->find($attemptId);
    }

    private function eligible(
        ?ExamAttempt $attempt,
        bool $retryFailed
    ): bool {
        if (! $attempt || ! $attempt->isSubmitted()) {
            return false;
        }

        return $attempt->evaluation_status ===
            ExamAttempt::EVALUATION_PENDING
            || (
                $retryFailed
                && $attempt->evaluation_status ===
                    ExamAttempt::EVALUATION_FAILED
            );
    }

    private function validateReference(
        ExamAttempt $attempt
    ): void {
        $session = ExamSession::query()
            ->where('school_id', $attempt->school_id)
            ->findOrFail($attempt->exam_session_id);

        $assignment = $session->exams()
            ->where('school_id', $attempt->school_id)
            ->where(
                'exam_version_id',
                $attempt->exam_version_id
            )
            ->with('examVersion.examPackage')
            ->firstOrFail();

        $version = $assignment->examVersion;
        $package = $version?->examPackage;

        if (
            ! $version
            || ! $package
            || $session->status !== 'scheduled'
            || (int) $version->school_id !== (int) $attempt->school_id
            || (int) $package->school_id !== (int) $attempt->school_id
            || (int) $package->exam_period_id !== (int) $session->exam_period_id
            || $version->status !== 'published'
            || $version->published_at === null
            || $assignment->planned_revision !== $attempt->planned_revision
            || $version->draft_revision !== $attempt->planned_revision
            || $attempt->main_started_at === null
            || $attempt->main_deadline_at === null
            || $attempt->submitted_at < $attempt->main_started_at
            || $attempt->submitted_at > $attempt->main_deadline_at
        ) {
            throw new LogicException(
                'Invalid evaluation reference.'
            );
        }

        $attempt->setRelation('examVersion', $version);
    }

    private function recordFailure(
        int $schoolId,
        int $attemptId,
        bool $retryFailed,
        string $code
    ): string {
        return DB::transaction(function () use (
            $schoolId,
            $attemptId,
            $retryFailed,
            $code
        ) {
            $attempt = $this->lockAttempt(
                $schoolId,
                $attemptId
            );

            // Another worker may have completed evaluation
            // after the original transaction rolled back.
            if (! $this->eligible($attempt, $retryFailed)) {
                return self::SKIPPED;
            }

            $attempt->evaluation_status =
                ExamAttempt::EVALUATION_FAILED;

            $attempt->evaluation_error_code = $code;
            $attempt->evaluated_at = null;
            $attempt->save();

            return self::FAILED;
        }, 3);
    }

    public function evaluate(
        int $schoolId,
        int $attemptId,
        bool $retryFailed = false
    ): string {
        $this->utc();

        $stage = 'evaluation_reference';

        try {
            return DB::transaction(function () use (
                $schoolId,
                $attemptId,
                $retryFailed,
                &$stage
            ) {
                $stage = 'evaluation_reference';

                $attempt = $this->lockAttempt(
                    $schoolId,
                    $attemptId
                );

                if (! $this->eligible($attempt, $retryFailed)) {
                    return self::SKIPPED;
                }

                $this->validateReference($attempt);

                $stage = 'evaluation_snapshot';

                ExamAttemptQuestion::query()
                    ->where('school_id', $schoolId)
                    ->where('exam_attempt_id', $attemptId)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);

                $snapshot = $this->questions->snapshot($attempt);

                $results = [];

                foreach ($snapshot as $question) {
                    if (
                        $question->evaluation_status !== null
                        || $question->normalized_credit !== null
                        || $question->evaluated_at !== null
                    ) {
                        throw new LogicException(
                            'Unexpected existing evaluation result.'
                        );
                    }

                    $stage = 'evaluation_answer';

                    $results[$question->id] =
                        $this->credit->evaluate(
                            $attempt,
                            $question
                        );

                    $stage = 'evaluation_snapshot';
                }

                $stage = 'evaluation_persistence';

                $now = now('UTC')->startOfSecond();

                foreach ($snapshot as $question) {
                    $result = $results[$question->id];

                    $question->evaluation_status =
                        $result['status'];

                    $question->normalized_credit =
                        $result['credit'];

                    $question->evaluated_at =
                        $result['status'] ===
                            ExamAttemptQuestion::EVALUATED
                            ? $now
                            : null;

                    // Preserve the original answer modification timestamp.
                    $question->timestamps = false;
                    $question->save();
                }

                $attempt->evaluation_status =
                    ExamAttempt::EVALUATION_COMPLETED;

                $attempt->evaluation_error_code = null;
                $attempt->evaluated_at = $now;
                $attempt->save();

                return self::COMPLETED;
            }, 3);
        } catch (Throwable $exception) {
            // Never expose exception messages, SQL bindings,
            // answers, keys or scoring configuration.
            try {
                return $this->recordFailure(
                    $schoolId,
                    $attemptId,
                    $retryFailed,
                    $stage
                );
            } catch (Throwable $failure) {
                // If failure persistence is unavailable,
                // the original transaction remains rolled back.
                return self::FAILED;
            }
        }
    }

    public function sweep(): array
    {
        $this->utc();

        $counts = [
            self::COMPLETED => 0,
            self::FAILED => 0,
            self::SKIPPED => 0,
        ];

        ExamAttempt::query()
            ->select(['id', 'school_id'])
            ->where(
                'evaluation_status',
                ExamAttempt::EVALUATION_PENDING
            )
            ->whereIn('status', [
                ExamAttempt::SUBMITTED,
                ExamAttempt::AUTO_SUBMITTED,
            ])
            ->whereNotNull('submitted_at')
            ->chunkById(100, function ($rows) use (&$counts) {
                foreach ($rows as $row) {
                    $result = $this->evaluate(
                        (int) $row->school_id,
                        (int) $row->id
                    );

                    $counts[$result]++;
                }
            });

        return $counts;
    }
}