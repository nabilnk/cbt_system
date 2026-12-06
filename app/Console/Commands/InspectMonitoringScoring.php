<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Diagnostics\MonitoringScoringContract;
use Illuminate\Console\Command;
use Throwable;

final class InspectMonitoringScoring extends Command
{
    protected $signature = 'cbt:inspect-monitoring-scoring';
    protected $description = 'Inspect monitoring and scoring integration contracts without changing data';

    public function handle(MonitoringScoringContract $contract): int
    {
        if (!app()->environment('local', 'testing')) {
            $this->error('Diagnostic available only in local/testing.');
            return self::FAILURE;
        }
        try {
            $checks = $contract->inspect();
        } catch (Throwable) {
            $this->error('Contract inspection unavailable. Check local configuration.');
            return self::FAILURE;
        }
        $rows = [];
        foreach ($checks as $name => $ok) {
            $rows[] = [$name, $ok ? 'PASS' : 'FAIL'];
        }
        $this->table(['Contract', 'Status'], $rows);
        $failed = count(array_filter($checks, static fn ($ok) => !$ok));
        $this->line(count($checks).' checks; '.$failed.' failed. Structural inspection only.');
        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}