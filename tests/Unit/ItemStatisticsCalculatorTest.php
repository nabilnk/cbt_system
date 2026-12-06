<?php

namespace Tests\Unit;

use App\Services\Exams\ItemStatisticsCalculator;
use LogicException;
use PHPUnit\Framework\TestCase;

class ItemStatisticsCalculatorTest extends TestCase
{
    /** null = blank; numeric 0 = nonblank zero. All data synthetic. */
    private function matrix(array $rows, int $absent = 0): array
    {
        $types = ['single_choice', 'multiple_choice', 'categorical', 'matching', 'short_answer', 'essay'];
        $columns = [];
        foreach ($rows[0] as $j => $value) {
            $columns[] = ['question_version_id' => 100 + $j, 'type' => $types[$j % 6], 'weight_points' => 1];
        }
        $members = $responses = [];
        foreach ($rows as $i => $row) {
            $members[] = ['student_id' => $i + 1, 'attempt_id' => $i + 1, 'state' => 'eligible'];
            $cells = [];
            foreach ($row as $j => $value) {
                $cells[] = $columns[$j] + ['credit' => number_format((float) ($value ?? 0), 10, '.', ''), 'blank' => $value === null];
            }
            $responses[] = ['attempt_id' => $i + 1, 'cells' => $cells];
        }
        for ($i = 0; $i < $absent; $i++) {
            $members[] = ['student_id' => count($members) + 1, 'attempt_id' => null, 'state' => 'not_started'];
        }
        return ['schema_version' => 1, 'columns' => $columns, 'members' => $members, 'responses' => $responses];
    }

    private function analyze(array $rows, int $absent = 0): array
    {
        return (new ItemStatisticsCalculator())->calculate($this->matrix($rows, $absent));
    }

    public function test_item_statistics_empirical_difficulty_90_and_10_percent(): void
    {
        $rows = array_merge(array_fill(0, 9, [1, 0]), [[0, 1]]);
        [$easy, $hard] = $this->analyze($rows);
        $this->assertSame('0.9000000000', $easy['mean_credit']);
        $this->assertSame('0.1000000000', $easy['empirical_difficulty']);
        $this->assertSame('0.9000000000', $hard['empirical_difficulty']);
        $this->assertSame(9, $easy['full_credit_count']);
        $this->assertSame(1, $hard['full_credit_count']);
    }

    public function test_item_statistics_distinct_credit_buckets_and_population_sd(): void
    {
        $a = $this->analyze([[null], [0], [0.5], [1]])[0];
        foreach (['full_credit_count', 'partial_credit_count', 'zero_nonblank_count', 'blank_count'] as $key) {
            $this->assertSame(1, $a[$key]);
        }
        $this->assertSame('0.3750000000', $a['mean_credit']);
        $this->assertSame('0.6250000000', $a['empirical_difficulty']);
        $this->assertEqualsWithDelta(sqrt(0.171875), (float) $a['population_sd'], 1e-10);
    }

    public function test_item_statistics_absence_not_in_denominator(): void
    {
        $a = $this->analyze([[1], [0.5]], 3)[0];
        $this->assertSame(2, $a['participants']);
        $this->assertSame('0.7500000000', $a['mean_credit']);
        $this->assertSame(0, $a['blank_count']);
    }

    public function test_item_statistics_positive_item_rest_correlation(): void
    {
        $a = $this->analyze([[0, 0], [0.5, 0.5], [1, 1]]);
        $this->assertSame('1.0000000000', $a[0]['item_rest_correlation']);
        $this->assertSame('1.0000000000', $a[1]['item_rest_correlation']);
        $this->assertNull($a[0]['undefined_correlation_reason']);
    }

    public function test_item_statistics_negative_item_rest_correlation(): void
    {
        $a = $this->analyze([[0, 1], [0.5, 0.5], [1, 0]]);
        $this->assertSame('-1.0000000000', $a[0]['item_rest_correlation']);
        $this->assertSame('-1.0000000000', $a[1]['item_rest_correlation']);
    }

    public function test_item_statistics_zero_item_rest_correlation(): void
    {
        $a = $this->analyze([[0, 0], [0, 1], [1, 0], [1, 1]]);
        $this->assertSame('0.0000000000', $a[0]['item_rest_correlation']);
        $this->assertNull($a[0]['undefined_correlation_reason']);
    }

    public function test_item_statistics_constant_item_and_constant_rest(): void
    {
        $a = $this->analyze([[1, 0], [1, 1]]);
        $this->assertTrue($a[0]['constant_item']);
        $this->assertSame('constant_item', $a[0]['undefined_correlation_reason']);
        $this->assertSame('constant_rest', $a[1]['undefined_correlation_reason']);
        $this->assertNull($a[0]['item_rest_correlation']);
        $this->assertNull($a[1]['item_rest_correlation']);
        $this->assertSame('0.0000000000', $a[0]['population_sd']);
    }

    public function test_item_statistics_single_item_has_no_rest(): void
    {
        $a = $this->analyze([[0], [1]])[0];
        $this->assertSame('no_rest_items', $a['undefined_correlation_reason']);
        $this->assertNull($a['item_rest_correlation']);
        $this->assertSame('0.5000000000', $a['population_sd']);
    }

    public function test_item_statistics_single_participant_is_not_calibration(): void
    {
        $a = $this->analyze([[0.5, 1]])[0];
        $this->assertSame('insufficient_participants', $a['undefined_correlation_reason']);
        $this->assertNull($a['item_rest_correlation']);
        $this->assertSame('0.5000000000', $a['mean_credit']);
    }

    public function test_item_statistics_six_types_and_ignores_manual_weights(): void
    {
        $m = $this->matrix([[1, 0.5, 0, 1, 0.3, 0.75], [0, 1, 0.5, 0, 1, 0.25]]);
        $calculator = new ItemStatisticsCalculator();
        $first = $calculator->calculate($m);
        $this->assertCount(6, $first);
        $this->assertSame('0.5000000000', $first[5]['mean_credit']);
        $m['columns'][0]['weight_points'] = 1000;
        foreach ($m['responses'] as &$row) {
            $row['cells'][0]['weight_points'] = 1000;
        }
        unset($row);
        $this->assertSame($first, $calculator->calculate($m));
    }

    public function test_item_statistics_rejects_credit_outside_range(): void
    {
        $m = $this->matrix([[1]]);
        $m['responses'][0]['cells'][0]['credit'] = '1.0000000001';
        $this->expectException(LogicException::class);
        (new ItemStatisticsCalculator())->calculate($m);
    }

    public function test_item_statistics_rejects_blank_with_nonzero_credit(): void
    {
        $m = $this->matrix([[1]]);
        $m['responses'][0]['cells'][0]['blank'] = true;
        $this->expectException(LogicException::class);
        (new ItemStatisticsCalculator())->calculate($m);
    }

    public function test_item_statistics_rejects_misaligned_question_version(): void
    {
        $m = $this->matrix([[1, 0]]);
        $m['responses'][0]['cells'] = array_reverse($m['responses'][0]['cells']);
        $this->expectException(LogicException::class);
        (new ItemStatisticsCalculator())->calculate($m);
    }

    public function test_item_statistics_rejects_duplicate_response(): void
    {
        $m = $this->matrix([[1], [0]]);
        $m['responses'][1]['attempt_id'] = $m['responses'][0]['attempt_id'];
        $this->expectException(LogicException::class);
        (new ItemStatisticsCalculator())->calculate($m);
    }
}