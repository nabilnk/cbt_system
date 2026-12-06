<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Scoring\Research\ResponseMatrix;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ResponseMatrixTest extends TestCase
{
    public function test_partial_credit_is_included(): void
    {
        $result = ResponseMatrix::summarize([
            101 => [11 => 1, 12 => 0],
            102 => [12 => 0.5, 11 => 1],
            103 => [11 => 0.5, 12 => 0],
        ]);
        self::assertSame(3, $result['participant_count']);
        self::assertEqualsWithDelta(2.5 / 3, $result['mean_credit'][11], 1e-12);
        self::assertEqualsWithDelta(0.5 / 3, $result['mean_credit'][12], 1e-12);
    }

    public function test_missing_item_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ResponseMatrix::summarize([[11 => 1], [12 => 0]]);
    }

    public function test_invalid_credit_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ResponseMatrix::summarize([[11 => NAN]]);
    }

    public function test_empty_cohort_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ResponseMatrix::summarize([]);
    }
}