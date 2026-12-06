<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Exams\ExamItemAnalysisService;
use Illuminate\Console\Command;
use Throwable;

final class InspectExamItemAnalysis extends Command
{
    protected $signature = 'cbt:inspect-item-analysis {--school=} {--period=} {--package=} {--exam-version=}';
    protected $description = 'Inspect internal descriptive item analysis readiness and summary';

    public function handle(ExamItemAnalysisService $service): int
    {
        $ids = [];
        foreach (['school', 'period', 'package', 'exam-version'] as $key) {
            $id = filter_var($this->option($key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($id === false) {
                $this->error('All four positive identifiers are required.');
                return self::FAILURE;
            }
            $ids[] = $id;
        }
        try {
            $result = $service->inspect(...$ids);
            $this->line(json_encode(['status' => $result['status'], 'summary' => $result['summary']], JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Item analysis failed. Verify scope, integrity and size limits.');
            return self::FAILURE;
        }
    }
}