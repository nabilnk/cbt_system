<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ResultScopeOptions
{
    public function __construct(
        private ResultPublicationAccess $access
    ) {}

    public function forAdmin(User $actor): array
    {
        $school = $this->access->requireRole($actor, 'admin');
        $this->access->requireFreshRole($actor, $school, 'admin');

        return DB::table('exam_periods as p')
            ->join('exam_packages as k', function ($join) {
                $join->on('k.exam_period_id', '=', 'p.id')
                    ->on('k.school_id', '=', 'p.school_id');
            })
            ->join('subjects as s', function ($join) {
                $join->on('s.id', '=', 'k.subject_id')
                    ->on('s.school_id', '=', 'k.school_id');
            })
            ->join('exam_versions as v', function ($join) {
                $join->on('v.exam_package_id', '=', 'k.id')
                    ->on('v.school_id', '=', 'k.school_id');
            })
            ->where('p.school_id', $school)
            ->where('v.status', 'published')
            ->whereNotNull('v.published_at')
            ->orderByDesc('p.starts_on')
            ->orderBy('p.id')
            ->orderBy('s.name')
            ->orderBy('k.id')
            ->orderByDesc('v.version_number')
            ->get([
                'p.id as period',
                'p.name as period_name',
                'k.id as package',
                's.name as package_name',
                'v.id as version',
                'v.version_number',
                'v.title as version_name',
            ])
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    /**
     * Keep only the longest valid prefix of the
     * selected school-scoped path.
     */
    public function normalize(
        array $scope,
        array $options
    ): array {
        $rows = collect($options);
        $selected = [];

        foreach (['period', 'package', 'version'] as $key) {
            if (!isset($scope[$key])) {
                break;
            }

            $rows = $rows->filter(
                fn ($row) =>
                    (int) $row[$key] === (int) $scope[$key]
            );

            if ($rows->isEmpty()) {
                break;
            }

            $selected[$key] = (int) $scope[$key];
        }

        return $selected;
    }
}