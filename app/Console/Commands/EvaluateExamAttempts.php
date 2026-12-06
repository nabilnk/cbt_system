<?php

namespace App\Console\Commands;

use App\Services\Exams\ExamAnswerEvaluationService;
use Illuminate\Console\Command;
use Throwable;

class EvaluateExamAttempts extends Command
{
    protected $signature = 'cbt:evaluate-exams
        {--retry-failed : Retry one failed evaluation}
        {--school= : School ID}
        {--attempt= : Attempt ID}';

    protected $description =
        'Evaluate submitted main exam answers';

    public function handle(
        ExamAnswerEvaluationService $service
    ): int {
        $retry = (bool) $this->option('retry-failed');
        $school = $this->option('school');
        $attempt = $this->option('attempt');

        try {
            if ($retry) {
                if (
                    ! ctype_digit((string) $school)
                    || ! ctype_digit((string) $attempt)
                    || (int) $school < 1
                    || (int) $attempt < 1
                ) {
                    $this->error(
                        'Retry requires valid school and attempt IDs.'
                    );

                    return self::FAILURE;
                }

                $result = $service->evaluate(
                    (int) $school,
                    (int) $attempt,
                    true
                );

                $this->info('Evaluation: '.$result);

                return $result ===
                    ExamAnswerEvaluationService::COMPLETED
                    ? self::SUCCESS
                    : self::FAILURE;
            }

            if ($school !== null || $attempt !== null) {
                $this->error(
                    'School and attempt options require --retry-failed.'
                );

                return self::FAILURE;
            }

            $counts = $service->sweep();

            $this->info(
                'Completed: '.$counts['completed']
                .' | Failed: '.$counts['failed']
                .' | Skipped: '.$counts['skipped']
            );

            return $counts['failed'] === 0
                ? self::SUCCESS
                : self::FAILURE;
        } catch (Throwable $exception) {
            $this->error('Evaluation worker unavailable.');

            return self::FAILURE;
        }
    }
}