<?php

namespace App\Console\Commands;

use App\Services\Exams\RegularExamScoringService;
use Illuminate\Console\Command;
use Throwable;

class CalculateRegularScores extends Command
{
    protected $signature = 'cbt:score-regular {--school=} {--attempt=}';
    protected $description = 'Calculate internal regular scores for fully evaluated main attempts';

    public function handle(RegularExamScoringService $service): int
    {
        $school = $this->option('school');
        $attempt = $this->option('attempt');
        try {
            if ($school !== null || $attempt !== null) {
                $s = filter_var($school, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $a = filter_var($attempt, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($s === false || $a === false) {
                    $this->error('Both valid school and attempt IDs are required.');
                    return self::FAILURE;
                }
                $status = $service->calculate($s, $a);
                $this->info('Regular scoring: '.$status);
                return in_array($status, ['created', 'unchanged'], true) ? self::SUCCESS : self::FAILURE;
            }
            $c = $service->sweep();
            $this->info('Created: '.$c['created'].' | Unchanged: '.$c['unchanged']
                .' | Waiting: '.$c['waiting'].' | Skipped: '.$c['skipped'].' | Failed: '.$c['failed']);
            return $c['failed'] === 0 ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $e) {
            $this->error('Regular scoring unavailable or inconsistent input.');
            return self::FAILURE;
        }
    }
}