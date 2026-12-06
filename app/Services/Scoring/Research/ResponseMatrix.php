<?php

declare(strict_types=1);

namespace App\Services\Scoring\Research;

use InvalidArgumentException;

final class ResponseMatrix
{
    public static function summarize(array $rows): array
    {
        if ($rows === []) {
            throw new InvalidArgumentException('Empty cohort.');
        }
        $first = reset($rows);
        if (!is_array($first) || $first === []) {
            throw new InvalidArgumentException('Empty item set.');
        }
        $ids = array_keys($first);
        $sums = array_fill_keys($ids, 0.0);
        foreach ($rows as $row) {
            if (!is_array($row) || count($row) !== count($ids)) {
                throw new InvalidArgumentException('Inconsistent item set.');
            }
            foreach ($ids as $id) {
                if (!array_key_exists($id, $row)) {
                    throw new InvalidArgumentException('Missing item.');
                }
                $credit = $row[$id];
                if ((!is_int($credit) && !is_float($credit))
                    || !is_finite((float) $credit)
                    || $credit < 0 || $credit > 1) {
                    throw new InvalidArgumentException('Invalid credit.');
                }
                $sums[$id] += $credit;
            }
        }
        $means = [];
        foreach ($sums as $id => $sum) {
            $means[$id] = $sum / count($rows);
        }
        return ['participant_count' => count($rows), 'mean_credit' => $means];
    }
}