<?php

declare(strict_types=1);

// Synthetic research only. No Laravel bootstrap, database, network or real student data.
function empirical(array $rows, float $alpha = 1.0): array
{
    if (!array_is_list($rows) || $rows === [] || !is_finite($alpha) || $alpha < 0 || $alpha > 2) {
        throw new InvalidArgumentException('Invalid research input.');
    }
    $n = count($rows);
    $k = is_array($rows[0]) ? count($rows[0]) : 0;
    if ($k < 1 || $k > 200 || $n > 2000 || $n * $k > 200000) {
        throw new InvalidArgumentException('Invalid matrix size.');
    }
    $sum = array_fill(0, $k, 0.0);
    foreach ($rows as $row) {
        if (!is_array($row) || !array_is_list($row) || count($row) !== $k) {
            throw new InvalidArgumentException('Invalid matrix alignment.');
        }
        foreach ($row as $j => $c) {
            if ((!is_int($c) && !is_float($c)) || !is_finite((float) $c) || $c < 0 || $c > 1) {
                throw new InvalidArgumentException('Invalid credit.');
            }
            $sum[$j] += $c;
        }
    }
    $mean = array_map(static fn ($s) => $s / $n, $sum);
    $weights = array_map(static fn ($p) => 1 + $alpha * (1 - $p), $mean);
    $denominator = array_sum($weights);
    $scores = [];
    foreach ($rows as $row) {
        $weighted = 0.0;
        foreach ($row as $j => $c) {
            $weighted += $weights[$j] * $c;
        }
        $scores[] = 100 * $weighted / $denominator;
    }
    return ['mean' => $mean, 'weights' => $weights, 'scores' => $scores];
}

// EAP with fixed illustrative parameters and standard-normal prior, D=1.
// This is not a calibration routine and is not a production scoring strategy.
function eap(array $responses, array $items): float
{
    $logPosterior = [];
    $grid = [];
    for ($q = -60; $q <= 60; $q++) {
        $theta = $q / 10;
        $lp = -0.5 * $theta * $theta;
        foreach ($items as $j => $item) {
            // GPCM with item slope and step difficulties; one step reduces to 2PL.
            $logits = [0.0];
            foreach ($item['steps'] as $b) {
                $logits[] = end($logits) + $item['a'] * ($theta - $b);
            }
            $max = max($logits);
            $logZ = $max + log(array_sum(array_map(static fn ($v) => exp($v - $max), $logits)));
            $lp += $logits[$responses[$j]] - $logZ;
        }
        $grid[] = $theta;
        $logPosterior[] = $lp;
    }
    $max = max($logPosterior);
    $sum = 0.0;
    $weighted = 0.0;
    foreach ($logPosterior as $i => $lp) {
        $w = exp($lp - $max);
        $sum += $w;
        $weighted += $grid[$i] * $w;
    }
    return $weighted / $sum;
}

function check(string $name, bool $condition): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: $name\n");
        exit(1);
    }
    echo "PASS: $name\n";
}

function near(float $a, float $b): bool
{
    return abs($a - $b) < 1e-9;
}

function rejects(array $rows): bool
{
    try {
        empirical($rows);
        return false;
    } catch (InvalidArgumentException) {
        return true;
    }
}

// 100 synthetic eligible participants, two dichotomous items.
// A=easy only, B=hard only; 90 full on easy, 10 full on hard.
$rows = array_merge(array_fill(0, 81, [1, 0]), [[0, 1]], array_fill(0, 9, [1, 1]), array_fill(0, 9, [0, 0]));
$r = empirical($rows);
check('01 actual cohort proportions', near($r['mean'][0], .9) && near($r['mean'][1], .1));
check('02 bounded difficulty weights', near($r['weights'][0], 1.1) && near($r['weights'][1], 1.9));
check('03 same raw total different empirical score', near($r['scores'][0], 100 * 1.1 / 3) && near($r['scores'][81], 100 * 1.9 / 3));
check('04 all full is 100', near($r['scores'][82], 100));
check('05 all zero is 0', near($r['scores'][91], 0));
check('06 alpha zero equals equal weighting', near(empirical($rows, 0)['scores'][0], 50));
$partial = empirical([[0], [.3], [.5], [1]]);
check('07 arbitrary partial credit preserved', near($partial['scores'][1], 30) && near($partial['scores'][2], 50));
check('08 row order invariance', near(empirical(array_reverse($rows))['scores'][99], $r['scores'][0]));
check('09 column permutation invariance', near(empirical(array_map(static fn ($x) => array_reverse($x), $rows))['scores'][0], $r['scores'][0]));
check('10 cohort composition changes weight', !near(empirical(array_merge($rows, array_fill(0, 20, [0, 1])))['weights'][0], $r['weights'][0]));
check('11 reject missing cell', rejects([[1, 0], [1]]));
check('12 reject invalid credit', rejects([[1.01]]) && rejects([[null]]) && rejects([[NAN]]));
$rasch = [['a' => 1.0, 'steps' => [-1.5]], ['a' => 1.0, 'steps' => [1.5]]];
$twoPl = [['a' => .7, 'steps' => [-1.5]], ['a' => 1.5, 'steps' => [1.5]]];
check('13 Rasch equal totals equal EAP', near(eap([1, 0], $rasch), eap([0, 1], $rasch)));
check('14 illustrative 2PL differing slopes', eap([0, 1], $twoPl) > eap([1, 0], $twoPl));
$gpcm = [['a' => 1.2, 'steps' => [-.5, .8]]];
check('15 GPCM ordered category EAP', eap([0], $gpcm) < eap([1], $gpcm) && eap([1], $gpcm) < eap([2], $gpcm));
check('16 constant data mathematically finite (not production eligibility)', near(empirical([[1, 0], [1, 0]])['scores'][0], 100 / 3));

echo "\nSYNTHETIC RESULTS (not production scores)\n";
foreach ([0.0, .5, 1.0, 2.0] as $alpha) {
    $x = empirical($rows, $alpha);
    printf("alpha=%.1f A=%.4f B=%.4f cohort_mean=%.4f\n", $alpha, $x['scores'][0], $x['scores'][81], array_sum($x['scores']) / count($rows));
}
printf("Rasch EAP A=%.6f B=%.6f\n", eap([1, 0], $rasch), eap([0, 1], $rasch));
printf("2PL EAP A=%.6f B=%.6f\n", eap([1, 0], $twoPl), eap([0, 1], $twoPl));
printf("GPCM EAP categories 0/1/2: %.6f %.6f %.6f\n", eap([0], $gpcm), eap([1], $gpcm), eap([2], $gpcm));
// Monte Carlo: independent Bernoulli item outcomes, p=.9 and .1, 1000 replicates.
// Illustrates sampling variation only, not a real IRT calibration or sample-size rule.
mt_srand(6807, MT_RAND_MT19937);
foreach ([30, 100, 220, 500] as $n) {
    $ratios = [];
    for ($rep = 0; $rep < 1000; $rep++) {
        $easy = 0;
        $hard = 0;
        for ($i = 0; $i < $n; $i++) {
            $easy += (int) (mt_rand(1, 100) <= 90);
            $hard += (int) (mt_rand(1, 100) <= 10);
        }
        $ratios[] = (2 - $hard / $n) / (2 - $easy / $n);
    }
    sort($ratios, SORT_NUMERIC);
    printf("N=%d ratio p2.5=%.4f p97.5=%.4f\n", $n, $ratios[24], $ratios[974]);
}
echo "\n16/16 synthetic checks PASS\n";