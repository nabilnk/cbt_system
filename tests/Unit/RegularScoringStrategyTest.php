<?php

namespace Tests\Unit;

use App\Enums\QuestionType;
use App\Services\Scoring\RegularScoringStrategy;
use LogicException;
use PHPUnit\Framework\TestCase;

class RegularScoringStrategyTest extends TestCase
{
    private function settings(string $mode = 'equal', ?array $weights = null): array
    {
        return ['schema_version' => 1, 'scoring_mode' => 'regular',
            'weight_mode' => $mode, 'type_weights' => $weights];
    }

    private function item(int $id, string $credit, string $type = 'single_choice', int $weight = 1): array
    {
        return ['question_version_id' => $id, 'credit' => $credit, 'type' => $type, 'weight_points' => $weight];
    }

    private function weights(array $used): array
    {
        return array_replace(array_fill_keys(array_column(QuestionType::cases(), 'value'), 0), $used);
    }

    private function score(array $config, array $items): string
    {
        return (new RegularScoringStrategy())->calculate($config, $items);
    }

    public function test_regular_equal_ignores_individual_weights(): void
    {
        $this->assertSame('50.00', $this->score($this->settings(), [
            $this->item(1, '1.0000000000', weight: 999), $this->item(2, '0.0000000000'),
        ]));
    }

    public function test_regular_per_question_relative_weights(): void
    {
        $this->assertSame('25.00', $this->score($this->settings('per_question'), [
            $this->item(1, '1.0000000000'), $this->item(2, '0.0000000000', weight: 3),
        ]));
    }

    public function test_regular_by_type_distributes_type_total_not_per_item(): void
    {
        $this->assertSame('70.00', $this->score($this->settings('by_type', $this->weights(['single_choice' => 60, 'essay' => 40])), [
            $this->item(1, '1.0000000000'), $this->item(2, '0.0000000000'), $this->item(3, '1.0000000000', 'essay'),
        ]));
    }

    public function test_regular_rounds_only_final_value_half_up(): void
    {
        $this->assertSame('33.33', $this->score($this->settings(), [
            $this->item(1, '1.0000000000'), $this->item(2, '0.0000000000'), $this->item(3, '0.0000000000'),
        ]));
        $this->assertSame('12.35', $this->score($this->settings(), [$this->item(1, '0.1234500000')]));
        $this->assertSame('12.34', $this->score($this->settings(), [$this->item(1, '0.1234499999')]));
    }

    public function test_regular_by_type_exact_fractional_rounding(): void
    {
        $items = [$this->item(1, '0.0001000000'), $this->item(2, '0.0000000000', 'essay')];
        $config = $this->settings('by_type', $this->weights(['single_choice' => 50, 'essay' => 50]));
        $this->assertSame('0.01', $this->score($config, $items));
        $items[0]['credit'] = '0.0000999999';
        $this->assertSame('0.00', $this->score($config, $items));
    }

    public function test_regular_maximum_size_and_all_six_types(): void
    {
        $items = [];
        $types = array_column(QuestionType::cases(), 'value');
        for ($i = 1; $i <= 200; $i++) {
            $items[] = $this->item($i, '1.0000000000', $types[($i - 1) % 6], 1000);
        }
        $this->assertSame('100.00', $this->score($this->settings('per_question'), $items));
        $this->assertSame('100.00', $this->score($this->settings('by_type', array_combine($types, [20, 20, 20, 20, 10, 10])), $items));
        foreach ($items as &$item) { $item['credit'] = '0.0000000000'; }
        unset($item);
        $this->assertSame('0.00', $this->score($this->settings(), $items));
    }

    public function test_regular_rejects_empty_items(): void
    {
        $this->expectException(LogicException::class);
        $this->score($this->settings(), []);
    }

    public function test_regular_rejects_invalid_credit(): void
    {
        $this->expectException(LogicException::class);
        $this->score($this->settings(), [$this->item(1, '1.0000000001')]);
    }

    public function test_regular_rejects_duplicate_question(): void
    {
        $this->expectException(LogicException::class);
        $this->score($this->settings(), [$this->item(1, '1.0000000000'), $this->item(1, '0.0000000000')]);
    }

    public function test_regular_rejects_invalid_individual_weight(): void
    {
        $this->expectException(LogicException::class);
        $this->score($this->settings('per_question'), [$this->item(1, '1.0000000000', weight: 0)]);
    }

    public function test_regular_rejects_invalid_type_total_and_composition(): void
    {
        foreach ([['single_choice' => 90], ['single_choice' => 60, 'essay' => 40], ['single_choice' => 0, 'essay' => 100]] as $weights) {
            try {
                $this->score($this->settings('by_type', $this->weights($weights)), [$this->item(1, '1.0000000000')]);
                $this->fail('Invalid weights accepted.');
            } catch (LogicException $e) {
                $this->assertSame('Invalid regular scoring input.', $e->getMessage());
            }
        }
    }

    public function test_regular_rejects_response_based_mode(): void
    {
        $this->expectException(LogicException::class);
        $this->score(array_replace($this->settings(), ['scoring_mode' => 'response_based']), [$this->item(1, '1.0000000000')]);
    }
}