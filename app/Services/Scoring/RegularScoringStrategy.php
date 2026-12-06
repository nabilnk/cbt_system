<?php

declare(strict_types=1);

namespace App\Services\Scoring;

use App\Enums\QuestionType;
use LogicException;

final class RegularScoringStrategy implements ScoringStrategy
{
    public function algorithm(): string
    {
        return 'regular-v1';
    }

    private function requireValid(bool $valid): void
    {
        if (!$valid) {
            throw new LogicException('Invalid regular scoring input.');
        }
    }

    private function units(mixed $credit): int
    {
        $this->requireValid(is_string($credit)
            && preg_match('/^(?:0\.[0-9]{10}|1\.0{10})$/D', $credit) === 1);
        return (int) str_replace('.', '', $credit);
    }

    private function format(int $cents): string
    {
        $this->requireValid($cents >= 0 && $cents <= 10000);
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    public function calculate(array $config, array $items): string
    {
        $this->requireValid(PHP_INT_SIZE >= 8 && array_is_list($items)
            && count($items) >= 1 && count($items) <= 200);
        $mode = $config['weight_mode'] ?? null;
        $this->requireValid(($config['schema_version'] ?? null) === 1
            && ($config['scoring_mode'] ?? null) === 'regular'
            && in_array($mode, ['equal', 'by_type', 'per_question'], true)
            && array_key_exists('type_weights', $config));
        $types = array_column(QuestionType::cases(), 'value');
        $counts = $sums = array_fill_keys($types, 0);
        $seen = [];
        $numerator = $denominator = 0;
        foreach ($items as $item) {
            $id = $item['question_version_id'] ?? null;
            $type = $item['type'] ?? null;
            $weight = $item['weight_points'] ?? null;
            $this->requireValid(is_int($id) && $id > 0 && !isset($seen[$id])
                && in_array($type, $types, true)
                && is_int($weight) && $weight >= 1 && $weight <= 1000);
            $seen[$id] = true;
            $units = $this->units($item['credit'] ?? null);
            $counts[$type]++;
            $sums[$type] += $units;
            $w = $mode === 'per_question' ? $weight : 1;
            $numerator += $units * $w;
            $denominator += $w;
        }
        $weights = $config['type_weights'];
        if ($mode !== 'by_type') {
            $this->requireValid($weights === null);
            // Score in hundredths of one point: units / 10^6.
            $d = $denominator * 1000000;
            return $this->format(intdiv($numerator + intdiv($d, 2), $d));
        }

        $this->requireValid(is_array($weights) && count($weights) === count($types));
        $total = 0;
        $product = 1;
        foreach ($types as $type) {
            $w = $weights[$type] ?? null;
            $this->requireValid(is_int($w) && $w >= 0 && $w <= 100
                && (($counts[$type] > 0) === ($w > 0)));
            $total += $w;
            if ($counts[$type] > 0) {
                $product *= $counts[$type];
            }
        }
        $this->requireValid($total === 100);
        // Exact rational sum, splitting integer and fractional cents to avoid
        // overflowing a signed 64-bit integer (at most 200 items / 6 types).
        $common = $product * 100000000;
        $whole = $fraction = 0;
        foreach ($types as $type) {
            $n = $counts[$type];
            if ($n === 0) {
                continue;
            }
            $top = $sums[$type] * $weights[$type];
            $bottom = $n * 100000000;
            $whole += intdiv($top, $bottom);
            $fraction += ($top % $bottom) * intdiv($product, $n);
        }
        return $this->format($whole + intdiv($fraction + intdiv($common, 2), $common));
    }
}