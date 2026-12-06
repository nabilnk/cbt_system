<?php

declare(strict_types=1);

namespace App\Services\Exams;

use LogicException;

final class ExamItemAnalysisService
{
    public function __construct(
        private readonly ScoringCohortService $cohort,
        private readonly ItemStatisticsCalculator $calculator,
    ) {}

    /** Internal trusted caller only. Result is a point-in-time analysis, not a score. */
    public function inspect(int $schoolId, int $periodId, int $packageId, int $versionId): array
    {
        $cohort = $this->cohort->inspect($schoolId, $periodId, $packageId, $versionId);
        $result = [
            'status' => $cohort['status'],
            'method' => ItemStatisticsCalculator::METHOD,
            'cohort_summary' => $cohort['summary'],
            'cohort_fingerprint' => null,
            'analysis_fingerprint' => null,
            'summary' => null,
            'items' => null,
        ];
        if ($cohort['status'] !== ScoringCohortService::READY) {
            return $result;
        }
        $manifest = $cohort['manifest'];
        if (!is_array($manifest) || !is_string($cohort['fingerprint'])
            || hash('sha256', json_encode($manifest, JSON_THROW_ON_ERROR)) !== $cohort['fingerprint']
            || count($manifest['responses']) !== $cohort['summary']['eligible']
            || count($manifest['members']) !== $cohort['summary']['roster']
            || count($manifest['columns']) !== $cohort['summary']['items']) {
            throw new LogicException('Inconsistent ready cohort.');
        }
        $items = $this->calculator->calculate($manifest);
        $result['cohort_fingerprint'] = $cohort['fingerprint'];
        $result['summary'] = [
            'participants' => $cohort['summary']['eligible'],
            'items' => count($items),
            'constant_items' => count(array_filter($items, fn ($item) => $item['constant_item'])),
            'undefined_correlations' => count(array_filter($items, fn ($item) => $item['item_rest_correlation'] === null)),
        ];
        $result['items'] = $items;
        $result['analysis_fingerprint'] = hash('sha256', json_encode([
            'method' => $result['method'], 'cohort_fingerprint' => $result['cohort_fingerprint'], 'items' => $items,
        ], JSON_THROW_ON_ERROR));
        return $result;
    }
}