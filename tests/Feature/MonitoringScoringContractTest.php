<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\Diagnostics\MonitoringScoringContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MonitoringScoringContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_monitoring_scoring_contracts_are_registered(): void
    {
        $checks = app(MonitoringScoringContract::class)->inspect();
        $this->assertNotEmpty($checks);
        foreach ($checks as $name => $ok) {
            $this->assertTrue($ok, $name);
        }
    }

    public function test_monitoring_scoring_diagnostic_is_available_in_testing(): void
    {
        $this->artisan('cbt:inspect-monitoring-scoring')->assertExitCode(0);
    }
}