<?php

declare(strict_types=1);

namespace App\Services\Scoring;

interface ScoringStrategy
{
    public function algorithm(): string;

    /**
     * @param array $config Pinned scoring settings
     * @param array $items Validated per-question inputs (no raw answers)
     * @return string Score with exactly two decimal places
     */
    public function calculate(array $config, array $items): string;
}