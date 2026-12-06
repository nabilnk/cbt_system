<?php

declare(strict_types=1);
namespace App\Services\Exams;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

final class AnswerAnalysisReportService
{
    public function __construct(private ResultPublicationAccess $access, private ScoringCohortService $cohorts) {}

    public function report(User $actor, int $period, int $package, int $version): array
    {
        $school = $this->access->requireRole($actor, 'admin');
        return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
            School::query()->lockForUpdate()->findOrFail($school);
            $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
            $this->access->requireRole($fresh, 'admin');
            $result = $this->cohorts->inspect($school, $period, $package, $version);
            if ($result['status'] !== ScoringCohortService::READY) {
                return ['ready' => false, 'participants' => 0, 'rows' => []];
            }
            $m = $result['manifest'];
            $ids = array_column($m['columns'], 'question_version_id');
            $n = count($m['responses']);
            if ($n < 1 || !$ids || count(array_unique($ids)) !== count($ids) || $n !== $result['summary']['eligible']) {
                throw new LogicException('Invalid report input.');
            }
            $rows = [];
            foreach ($ids as $id) {
                $rows[$id] = ['item' => $id, 'full' => 0, 'partial' => 0, 'zero' => 0, 'blank' => 0, 'units' => 0];
            }
            foreach ($m['responses'] as $response) {
                if (array_column($response['cells'], 'question_version_id') !== $ids) {
                    throw new LogicException('Invalid report alignment.');
                }
                foreach ($response['cells'] as $cell) {
                    $credit = $cell['credit'];
                    if (!is_string($credit) || !preg_match('/^(?:0\.[0-9]{10}|1\.0{10})$/D', $credit) || !is_bool($cell['blank'])) {
                        throw new LogicException('Invalid report cell.');
                    }
                    $units = (int) str_replace('.', '', $credit);
                    if ($cell['blank'] && $units !== 0) throw new LogicException('Invalid blank response.');
                    $bucket = $cell['blank'] ? 'blank' : ($units === 10000000000 ? 'full' : ($units === 0 ? 'zero' : 'partial'));
                    $id = $cell['question_version_id'];
                    $rows[$id][$bucket]++;
                    $rows[$id]['units'] += $units;
                }
            }
            foreach ($rows as &$row) {
                $row['mean_percent'] = number_format($row['units'] / ($n * 10000000000) * 100, 2, '.', '');
                unset($row['units']);
            }
            unset($row);
            return ['ready' => true, 'participants' => $n, 'rows' => array_values($rows)];
        }, 3);
    }
}