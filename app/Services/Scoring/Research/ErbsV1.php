<?php

declare(strict_types=1);
namespace App\Services\Scoring\Research;

use LogicException;

final class ErbsV1
{
    public const METHOD = 'erbs-v1';
    private const U = 10000000000;
    private const B = 100000;

    private function check(bool $ok): void
    {
        if (!$ok) throw new LogicException('Invalid ERBS input.');
    }

    // Return exact product as [quotient, remainder] in base U.
    private function product(int $w, int $c): array
    {
        $q = intdiv($w, self::U) * $c;
        $r = $w % self::U;
        $a = intdiv($r, self::B); $b = $r % self::B;
        $x = intdiv($c, self::B); $y = $c % self::B;
        $mid = $a * $y + $b * $x;
        $low = ($mid % self::B) * self::B + $b * $y;
        return [$q + $a * $x + intdiv($mid, self::B) + intdiv($low, self::U), $low % self::U];
    }

    private function score(int $q, int $r, int $den): string
    {
        // Compare exact weighted mean against (2*k-1)/20000.
        // den <= 8e15; multiplying its remainder by 19999 is safe.
        $lo = 0; $hi = 10000;
        while ($lo < $hi) {
            $k = intdiv($lo + $hi + 1, 2);
            $t = 2 * $k - 1;
            $small = ($den % 20000) * $t;
            $thresholdQ = intdiv($den, 20000) * $t + intdiv($small, 20000);
            $thresholdR = ($small % 20000) * intdiv(self::U, 20000);
            if ($q > $thresholdQ || ($q === $thresholdQ && $r >= $thresholdR)) $lo = $k;
            else $hi = $k - 1;
        }
        return sprintf('%d.%02d', intdiv($lo, 100), $lo % 100);
    }

    public function calculate(array $manifest): array
    {
        $this->check(($manifest['schema_version'] ?? null) === 1 && ($manifest['scoring_mode'] ?? null) === 'response_based');
        $ids = array_column($manifest['columns'], 'question_version_id');
        $n = count($manifest['responses']); $k = count($ids);
        $this->check($n > 0 && $n <= 2000 && $k > 0 && $k <= 200 && $n*$k <= 200000 && count(array_unique($ids)) === $k);
        $eligible = [];
        foreach ($manifest['members'] as $member) {
            if ($member['state'] !== 'eligible') continue;
            $id = $member['attempt_id'];
            $this->check(is_int($id) && $id > 0 && !isset($eligible[$id]));
            $eligible[$id] = true;
        }
        $rows = []; $sums = array_fill(0, $k, 0); $min = array_fill(0,$k,self::U); $max = array_fill(0,$k,0); $blanks = array_fill(0,$k,0);
        foreach ($manifest['responses'] as $response) {
            $id = $response['attempt_id'];
            $this->check(is_int($id) && isset($eligible[$id]) && !isset($rows[$id]) && array_column($response['cells'],'question_version_id') === $ids);
            $row = [];
            foreach ($response['cells'] as $j => $cell) {
                $c = $cell['credit'];
                $this->check(is_string($c) && preg_match('/^(?:0\.[0-9]{10}|1\.0{10})$/D',$c) === 1 && is_bool($cell['blank']));
                $v = (int) str_replace('.', '', $c);
                $this->check(!$cell['blank'] || $v === 0);
                $row[] = $v; $sums[$j] += $v; $min[$j] = min($min[$j],$v); $max[$j] = max($max[$j],$v); $blanks[$j] += (int)$cell['blank'];
            }
            $rows[$id] = $row;
        }
        $this->check(count($eligible) === $n);
        $weights = []; $stats = []; $flags = ['approval_pending'];
        if ($n < 30 || $k < 5) $flags[] = 'small_cohort_or_form';
        foreach ($ids as $j => $id) {
            $weights[$j] = 2*$n*self::U - $sums[$j];
            $stats[] = ['question_version_id'=>$id,'credit_sum_units'=>$sums[$j],'weight_numerator'=>$weights[$j],'weight_denominator'=>$n*self::U,'blank_count'=>$blanks[$j]];
            if ($min[$j] === $max[$j]) $flags[] = 'constant_item:'.$id;
            if ($blanks[$j] > 0) $flags[] = 'review_blanks:'.$id;
            // Descriptive corrected item-rest correlation; not used for weighting.
            $sx=$sy=$sxx=$syy=$sxy=0.0;
            foreach ($rows as $row) {
                $x=$row[$j]/self::U; $y=(array_sum($row)-$row[$j])/self::U;
                $sx+=$x; $sy+=$y; $sxx+=$x*$x; $syy+=$y*$y; $sxy+=$x*$y;
            }
            $vx=$n*$sxx-$sx*$sx; $vy=$n*$syy-$sy*$sy;
            if ($vx <= 1e-10 || $vy <= 1e-10 || $n*$sxy-$sx*$sy < 0) $flags[]='review_item_rest:'.$id;
        }
        $den = array_sum($weights); $scores = [];
        foreach ($rows as $id => $row) {
            $q=$r=0;
            foreach ($row as $j=>$c) { [$a,$b]=$this->product($weights[$j],$c); $q+=$a; $r+=$b; }
            $q+=intdiv($r,self::U); $r%=self::U;
            $scores[$id]=$this->score($q,$r,$den);
        }
        ksort($scores);
        return ['algorithm'=>self::METHOD,'alpha'=>1,'scores'=>$scores,'items'=>$stats,'review_flags'=>$flags];
    }
}