<?php

declare(strict_types=1);

namespace App\Services\Exams;

use LogicException;

/** Descriptive statistics only; no scoring strategy or calibration. */
final class ItemStatisticsCalculator
{
    public const METHOD = 'normalized-credit-descriptive-v1';
    private const SCALE = 10000000000;
    private const TYPES = ['single_choice', 'multiple_choice', 'categorical', 'matching', 'short_answer', 'essay'];

    private function check(bool $valid): void
    {
        if (!$valid) {
            throw new LogicException('Invalid item analysis input.');
        }
    }

    private function listOf(mixed $value): array
    {
        $this->check(is_array($value) && array_is_list($value));
        return $value;
    }

    private function positiveId(mixed $value): int
    {
        $this->check(is_int($value) && $value > 0);
        return $value;
    }

    private function units(mixed $credit): int
    {
        $this->check(is_string($credit) && preg_match('/\A(?:0\.[0-9]{10}|1\.0000000000)\z/', $credit) === 1);
        return (int) str_replace('.', '', $credit);
    }

    private function decimal(float $value): string
    {
        $this->check(is_finite($value));
        return number_format($value, 10, '.', '');
    }

    /** Accept only the internal schema-1 manifest from a READY cohort. */
    public function calculate(array $manifest): array
    {
        $this->check(PHP_INT_SIZE >= 8 && ($manifest['schema_version'] ?? null) === 1);
        $columns = $this->listOf($manifest['columns'] ?? null);
        $members = $this->listOf($manifest['members'] ?? null);
        $responses = $this->listOf($manifest['responses'] ?? null);
        $k = count($columns);
        $n = count($responses);
        $this->check($k > 0 && $k <= 200 && $n > 0 && count($members) <= ScoringCohortService::MAX_ROSTER
            && count($members) * $k <= ScoringCohortService::MAX_CELLS && $n <= count($members));

        $eligible = [];
        $students = [];
        $attempts = [];
        foreach ($members as $member) {
            $this->check(is_array($member));
            $student = $this->positiveId($member['student_id'] ?? null);
            $this->check(!isset($students[$student]));
            $students[$student] = true;
            $state = $member['state'] ?? null;
            $this->check(in_array($state, ['eligible', 'not_started'], true));
            $attempt = $member['attempt_id'] ?? null;
            if ($attempt !== null) {
                $attempt = $this->positiveId($attempt);
                $this->check(!isset($attempts[$attempt]));
                $attempts[$attempt] = true;
            }
            if ($state === 'eligible') {
                $eligible[$this->positiveId($attempt)] = true;
            }
        }
        $this->check(count($eligible) === $n);

        $acc = [];
        $lastId = 0;
        foreach ($columns as $column) {
            $this->check(is_array($column));
            $id = $this->positiveId($column['question_version_id'] ?? null);
            $this->check($id > $lastId && in_array($column['type'] ?? null, self::TYPES, true)
                && is_int($column['weight_points'] ?? null) && $column['weight_points'] >= 1 && $column['weight_points'] <= 1000);
            $lastId = $id;
            $acc[] = ['sum' => 0, 'full' => 0, 'partial' => 0, 'zero_nonblank' => 0, 'blank' => 0,
                'ss' => 0.0, 'rest_ss' => 0.0, 'cross' => 0.0];
        }

        $totals = [];
        $grandTotal = 0;
        foreach ($responses as $i => $row) {
            $this->check(is_array($row));
            $attempt = $this->positiveId($row['attempt_id'] ?? null);
            $this->check(isset($eligible[$attempt]));
            unset($eligible[$attempt]);
            $cells = $this->listOf($row['cells'] ?? null);
            $this->check(count($cells) === $k);
            $total = 0;
            foreach ($cells as $j => $cell) {
                $this->check(is_array($cell));
                $column = $columns[$j];
                $this->check(($cell['question_version_id'] ?? null) === $column['question_version_id']
                    && ($cell['type'] ?? null) === $column['type']
                    && ($cell['weight_points'] ?? null) === $column['weight_points']
                    && is_bool($cell['blank'] ?? null));
                $u = $this->units($cell['credit'] ?? null);
                $this->check(!$cell['blank'] || $u === 0);
                $bucket = $cell['blank'] ? 'blank' : ($u === 0 ? 'zero_nonblank' : ($u === self::SCALE ? 'full' : 'partial'));
                $acc[$j][$bucket]++;
                $acc[$j]['sum'] += $u;
                $total += $u;
            }
            $totals[$i] = $total;
            $grandTotal += $total;
        }
        $this->check($eligible === []);

        // Centered second pass. Use integer totals before scaling to avoid
        // subtracting rounded item means from a rounded total score.
        foreach ($responses as $i => $row) {
            foreach ($row['cells'] as $j => $cell) {
                $u = $this->units($cell['credit']);
                $dx = ($u - $acc[$j]['sum'] / $n) / self::SCALE;
                $dy = (($totals[$i] - $u) - ($grandTotal - $acc[$j]['sum']) / $n) / self::SCALE;
                $acc[$j]['ss'] += $dx * $dx;
                $acc[$j]['rest_ss'] += $dy * $dy;
                $acc[$j]['cross'] += $dx * $dy;
            }
        }

        $items = [];
        foreach ($columns as $j => $column) {
            $a = $acc[$j];
            $mean = $a['sum'] / ($n * self::SCALE);
            $reason = match (true) {
                $n < 2 => 'insufficient_participants',
                $k < 2 => 'no_rest_items',
                $a['ss'] === 0.0 => 'constant_item',
                $a['rest_ss'] === 0.0 => 'constant_rest',
                default => null,
            };
            $correlation = null;
            if ($reason === null) {
                $r = $a['cross'] / sqrt($a['ss'] * $a['rest_ss']);
                $this->check(is_finite($r) && abs($r) <= 1.0000000001);
                $correlation = $this->decimal(max(-1.0, min(1.0, $r)));
            }
            $items[] = [
                'question_version_id' => $column['question_version_id'],
                'type' => $column['type'],
                'participants' => $n,
                'full_credit_count' => $a['full'],
                'partial_credit_count' => $a['partial'],
                'zero_nonblank_count' => $a['zero_nonblank'],
                'blank_count' => $a['blank'],
                'mean_credit' => $this->decimal($mean),
                'empirical_difficulty' => $this->decimal(1.0 - $mean),
                'population_sd' => $this->decimal(sqrt($a['ss'] / $n)),
                'item_rest_correlation' => $correlation,
                'undefined_correlation_reason' => $reason,
                'constant_item' => $a['ss'] === 0.0,
            ];
        }
        return $items;
    }
}