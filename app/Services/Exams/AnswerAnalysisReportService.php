<?php

declare(strict_types=1);
namespace App\Services\Exams;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

final class AnswerAnalysisReportService
{
    public function __construct(private ResultPublicationAccess $access, private ExamItemAnalysisService $analysis) {}

    public function report(User $actor, int $period, int $package, int $version): array
    {
        $school = $this->access->requireRole($actor, 'admin');
        return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
            School::query()->lockForUpdate()->findOrFail($school);
            $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
            $this->access->requireRole($fresh, 'admin');
            $result = $this->analysis->inspect($school, $period, $package, $version);
            if ($result['status'] !== ScoringCohortService::READY) {
                return ['ready' => false, 'participants' => 0, 'rows' => []];
            }
            $n = $result['summary']['participants'];
            $items = $result['items'];
            if (!is_int($n) || $n < 1 || !is_array($items) || !$items
                || count($items) !== $result['summary']['items']) {
                throw new LogicException('Invalid analysis report.');
            }
            $rows = [];
            foreach ($items as $item) {
                $id = $item['question_version_id'];
                if (isset($rows[$id]) || $item['participants'] !== $n
                    || $item['full_credit_count'] + $item['partial_credit_count']
                    + $item['zero_nonblank_count'] + $item['blank_count'] !== $n) {
                    throw new LogicException('Invalid analysis report item.');
                }
                $note = match ($item['undefined_correlation_reason']) {
                    'insufficient_participants' => 'Peserta belum mencukupi',
                    'no_rest_items' => 'Tidak ada butir pembanding',
                    'constant_item' => 'Capaian butir seragam',
                    'constant_rest' => 'Capaian butir pembanding seragam',
                    null => '—',
                    default => throw new LogicException('Unknown analysis reason.'),
                };
                $rows[$id] = [
                    'item' => $id,
                    'full' => $item['full_credit_count'],
                    'partial' => $item['partial_credit_count'],
                    'zero' => $item['zero_nonblank_count'],
                    'blank' => $item['blank_count'],
                    'mean_percent' => number_format((float) $item['mean_credit'] * 100, 2, '.', ''),
                    'difficulty_percent' => number_format((float) $item['empirical_difficulty'] * 100, 2, '.', ''),
                    'sd' => number_format((float) $item['population_sd'], 4, '.', ''),
                    'correlation' => $item['item_rest_correlation'] === null ? null
                        : number_format((float) $item['item_rest_correlation'], 4, '.', ''),
                    'note' => $note,
                ];
            }
            return ['ready' => true, 'participants' => $n, 'rows' => array_values($rows)];
        }, 3);
    }
}