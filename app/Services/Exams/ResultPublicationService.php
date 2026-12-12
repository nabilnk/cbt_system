<?php

declare(strict_types=1);
namespace App\Services\Exams;

use App\Models\{School, User, ExamAttempt, ExamVersion};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ResultPublicationService
{
    public function __construct(
        private ResultPublicationAccess $access,
        private ScoringCohortService $cohorts,
        private RegularExamScoringService $regular,
        private ResponseExamScoringService $response,
    ) {
    }

    private function requireReady(bool $ok): void
    {
        if (!$ok)
            throw ValidationException::withMessages(['publication' => 'Hasil belum siap dipublikasikan atau memerlukan peninjauan.']);
    }

    private function candidate(int $school, int $period, int $package, int $version, bool $verify): array
    {
        $configured = $this->scopedVersion($school,$period,$package,$version);
        $this->requireReady(($configured->exam_config['publication_mode'] ?? 'manual') !== 'automatic');
        $r = $this->cohorts->inspect($school, $period, $package, $version);
        $this->requireReady($r['status'] === ScoringCohortService::READY);
        $m = $r['manifest'];
        if ($m['scoring_mode'] === 'response_based') return $this->response->resolve($r);
        $this->requireReady($m['scoring_mode'] === 'regular');
        $rows = [];
        foreach ($m['members'] as $member) {
            if ($member['state'] !== 'eligible')
                continue;
            $attempt = $member['attempt_id'];
            if ($verify) {
                $this->requireReady($this->regular->calculate($school, $attempt) === RegularExamScoringService::UNCHANGED);
            }
            $score = DB::table('exam_regular_scores')->where('school_id', $school)
                ->where('exam_attempt_id', $attempt)->orderByDesc('revision')->first();
            $watermark = (int) DB::table('exam_essay_grades')->where('school_id', $school)
                ->where('exam_attempt_id', $attempt)->max('id');
            $this->requireReady($score !== null && $score->algorithm === 'regular-v1'
                && (int) $score->essay_grade_watermark === $watermark);
            $rows[] = [
                'exam_attempt_id' => $attempt,
                'student_id' => $member['student_id'],
                'regular_score_id' => (int) $score->id,
                'score_revision' => (int) $score->revision,
                'score' => number_format((float) $score->score, 2, '.', '')
            ];
        }
        $this->requireReady(count($rows) > 0);
        usort($rows, fn($a, $b) => $a['exam_attempt_id'] <=> $b['exam_attempt_id']);
        $hash = hash('sha256', json_encode([$r['fingerprint'], $rows], JSON_THROW_ON_ERROR));
        return ['key' => $m['key'], 'cohort' => $r['fingerprint'], 'fingerprint' => $hash, 'rows' => $rows];
    }

    private function scopedVersion(int $school, int $period, int $package, int $version): ExamVersion
    {
        return ExamVersion::query()->where('school_id',$school)->where('exam_package_id',$package)
            ->whereHas('examPackage',fn ($q) => $q->where('school_id',$school)->where('exam_period_id',$period))
            ->where('status','published')->whereNotNull('published_at')->findOrFail($version);
    }

    private function individualRows(int $school, ExamVersion $version)
    {
        return DB::table('exam_individual_publications as published')->join('exam_attempts as attempt', function ($join) {
            $join->on('attempt.id','=','published.exam_attempt_id')->on('attempt.school_id','=','published.school_id');
        })->where('published.school_id',$school)->where('attempt.exam_version_id',$version->id)
            ->where('attempt.planned_revision',$version->draft_revision);
    }

    public function preview(User $actor, int $period, int $package, int $version): array
    {
        $school = $this->access->requireRole($actor, 'admin');
        return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
            School::query()->lockForUpdate()->findOrFail($school);
            $this->access->requireFreshRole($actor, $school, 'admin', true);
            $c = $this->candidate($school, $period, $package, $version, false);
            $latest = $this->latest($school, $version, (int) $c['key']['planned_revision']);
            return [
                'count' => count($c['rows']),
                'fingerprint' => $c['fingerprint'],
                'previous_id' => $latest ? (int) $latest->id : null,
                'changed' => $latest && !hash_equals($latest->publication_fingerprint, $c['fingerprint'])
            ];
        }, 3);
    }

    public function publish(User $actor, int $period, int $package, int $version, string $expected, ?int $previous = null, ?string $reason = null): int
    {
        $school = $this->access->requireRole($actor, 'admin');
        return DB::transaction(function () use ($actor, $school, $period, $package, $version, $expected, $previous, $reason) {
            School::query()->lockForUpdate()->findOrFail($school);
            $fresh = $this->access->requireFreshRole($actor, $school, 'admin', true);
            $c = $this->candidate($school, $period, $package, $version, true);
            $this->requireReady(hash_equals($c['fingerprint'], $expected));
            $revision = $c['key']['planned_revision'];
            $old = $this->latest($school, $version, (int) $revision);
            if ($old && hash_equals($old->publication_fingerprint, $c['fingerprint'])) {
                return (int) $old->id;
            }
            $this->requireReady($old ? ($previous === (int) $old->id
                && is_string($reason) && mb_strlen(trim($reason)) >= 5 && mb_strlen($reason) <= 500
                && (int) $old->publication_revision < 2147483647) : ($previous === null && $reason === null));
            $id = DB::table('exam_result_publications')->insertGetId([
                'school_id' => $school,
                'exam_period_id' => $period,
                'exam_package_id' => $package,
                'exam_version_id' => $version,
                'planned_revision' => $revision,
                'cohort_fingerprint' => $c['cohort'],
                'publication_fingerprint' => $c['fingerprint'],
                'published_by' => $fresh->id,
                'published_at' => now('UTC')->startOfSecond(),
                'publication_revision' => $old ? (int) $old->publication_revision + 1 : 1,
                'previous_publication_id' => $old ? (int) $old->id : null,
                'revision_reason' => $old ? trim($reason) : null,
            ]);
            foreach (array_chunk($c['rows'], 100) as $chunk) {
                DB::table('exam_published_results')->insert(array_map(fn($row) => $row + [
                    'school_id' => $school,
                    'publication_id' => $id,
                ], $chunk));
            }
            return $id;
        }, 3);
    }

    private function latest(int $school, int $version, int $revision): ?object
    {
        return DB::table('exam_result_publications')->where('school_id', $school)
            ->where('exam_version_id', $version)->where('planned_revision', $revision)
            ->orderByDesc('publication_revision')->first();
    }

    public function recalculate(User $actor, int $period, int $package, int $version): array
    {
        $school = $this->access->requireRole($actor, 'admin');
        return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
            School::query()->lockForUpdate()->findOrFail($school);
            $this->access->requireFreshRole($actor, $school, 'admin', true);
            $r = $this->cohorts->inspect($school, $period, $package, $version);
            $this->requireReady($r['status'] === ScoringCohortService::READY);
            if ($r['manifest']['scoring_mode'] === 'response_based') {
                $run = $this->response->resolve($r, true);
                $n = count($run['rows']);
                return ['created' => $run['created'] ? $n : 0, 'unchanged' => $run['created'] ? 0 : $n];
            }
            $this->requireReady($r['manifest']['scoring_mode'] === 'regular');
            $counts = ['created' => 0, 'unchanged' => 0];
            foreach ($r['manifest']['members'] as $member) {
                if ($member['state'] !== 'eligible')
                    continue;
                $status = $this->regular->calculate($school, (int) $member['attempt_id']);
                $this->requireReady(array_key_exists($status, $counts));
                $counts[$status]++;
            }
            $this->requireReady(array_sum($counts) > 0);
            $this->candidate($school, $period, $package, $version, true);
            return $counts;
        }, 3);
    }

    public function report(User $actor, int $period, int $package, int $version): array
    {
        $school = $this->access->requireRole($actor, 'admin');
        return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
            School::query()->lockForUpdate()->findOrFail($school);
            $fresh = $this->access->requireFreshRole($actor, $school, 'admin', true);
            $configured = $this->scopedVersion($school,$period,$package,$version);
            if (($configured->exam_config['publication_mode'] ?? 'manual') === 'automatic') {
                $published = $this->individualRows($school,$configured)
                    ->join('users as student',fn ($join) => $join->on('student.id','=','attempt.student_id')->on('student.school_id','=','attempt.school_id'))
                    ->orderByDesc('published.score_revision')->get(['attempt.student_id','student.name','published.score','published.score_revision','published.published_at'])
                    ->unique('student_id')->values();
                $this->requireReady($published->isNotEmpty());
                $rows = $published->map(fn ($row) => ['student_id'=>(int)$row->student_id,'name'=>$row->name,
                    'score'=>number_format((float)$row->score,2,'.','')])->all();
                usort($rows, fn ($a,$b) => strnatcasecmp($a['name'],$b['name']) ?: $a['student_id'] <=> $b['student_id']);
                return ['published_at'=>$published->max('published_at'),'revision'=>(int)$published->max('score_revision'),'rows'=>$rows];
            }
            $c = $this->candidate($school, $period, $package, $version, false);
            $p = $this->latest($school, $version, (int) $c['key']['planned_revision']);
            $this->requireReady($p && (int) $p->exam_period_id === $period
                && (int) $p->exam_package_id === $package
                && hash_equals($p->publication_fingerprint, $c['fingerprint']));
            $stored = DB::table('exam_published_results')->where('school_id', $school)
                ->where('publication_id', $p->id)->orderBy('exam_attempt_id')->get();
            $this->requireReady($stored->count() === count($c['rows']));
            $rows = [];
            foreach ($c['rows'] as $i => $current) {
                $row = $stored[$i];
                $this->requireReady((int) $row->exam_attempt_id === (int) $current['exam_attempt_id']
                    && (int) $row->student_id === (int) $current['student_id']
                    && (int) $row->regular_score_id === (int) $current['regular_score_id']
                    && (int) $row->response_run_id === (int) ($current['response_run_id'] ?? 0)
                    && (int) $row->score_revision === (int) $current['score_revision']
                    && number_format((float) $row->score, 2, '.', '') === $current['score']);
                $rows[] = ['student_id' => (int) $row->student_id, 'score' => $current['score']];
            }
            $names = User::query()->where('school_id', $school)
                ->whereIn('id', array_column($rows, 'student_id'))->pluck('name', 'id');
            foreach ($rows as &$row) {
                $this->requireReady($names->has($row['student_id']));
                $row['name'] = (string) $names->get($row['student_id']);
            }
            unset($row);
            usort($rows, fn($a, $b) => strnatcasecmp($a['name'], $b['name']) ?: ($a['student_id'] <=> $b['student_id']));
            return ['published_at' => $p->published_at, 'revision' => (int) $p->publication_revision, 'rows' => $rows];
        }, 3);
    }

    public function history(User $actor, int $period, int $package, int $version): array
    {
        $school = $this->access->requireRole($actor, 'admin');
        return DB::transaction(function () use ($actor, $school, $period, $package, $version) {
            School::query()->lockForUpdate()->findOrFail($school);
            $this->access->requireFreshRole($actor, $school, 'admin', true);
            $configured = $this->scopedVersion($school,$period,$package,$version);
            if (($configured->exam_config['publication_mode'] ?? 'manual') === 'automatic') {
                return $this->individualRows($school,$configured)->orderByDesc('published.id')
                    ->get(['attempt.student_id','published.score','published.score_revision','published.published_at'])
                    ->map(fn ($row) => ['revision'=>$row->score_revision,'published_at'=>$row->published_at,
                        'published_by'=>null,'reason'=>'Publikasi otomatis','results'=>collect([$row])])->all();
            }
            $r = $this->cohorts->inspect($school, $period, $package, $version);
            $rows = DB::table('exam_result_publications')->where('school_id', $school)
                ->where('exam_period_id', $period)->where('exam_package_id', $package)
                ->where('exam_version_id', $version)->orderByDesc('publication_revision')->get();
            return $rows->map(function ($p) use ($school) {
                return [
                    'revision' => $p->publication_revision,
                    'published_at' => $p->published_at,
                    'published_by' => $p->published_by,
                    'reason' => $p->revision_reason,
                    'results' => DB::table('exam_published_results')->where('school_id', $school)
                        ->where('publication_id', $p->id)->orderBy('student_id')->get(['student_id', 'score', 'score_revision'])
                ];
            })->all();
        }, 3);
    }

    public function publishedStudentAttempts(User $actor, array $attempts): array
    {
        if ($attempts === []) {
            return [];
        }
        $school = $this->access->requireRole($actor, 'student');
        $official = DB::table('exam_published_results')->where('school_id', $school)
            ->where('student_id', $actor->id)->whereIn('exam_attempt_id', $attempts)->select('exam_attempt_id');
        $individual = DB::table('exam_individual_publications as publication')
            ->join('exam_attempts as attempt', function ($join) {
                $join->on('attempt.id', 'publication.exam_attempt_id')->on('attempt.school_id', 'publication.school_id');
            })->where('attempt.school_id', $school)->where('attempt.student_id', $actor->id)
            ->whereIn('attempt.id', $attempts)->select('publication.exam_attempt_id');

        return $official->union($individual)->pluck('exam_attempt_id')->map(fn ($id) => (int) $id)->all();
    }

    public function studentResult(User $actor, int $attempt): array
    {
        $school = $this->access->requireRole($actor, 'student');
        return DB::transaction(function () use ($actor, $school, $attempt) {
            School::query()->lockForUpdate()->findOrFail($school);
            $this->access->requireFreshRole($actor, $school, 'student', true);
            $owned = ExamAttempt::query()->where('school_id',$school)->where('student_id',$actor->id)->with('examVersion')->findOrFail($attempt);
            $config = $owned->examVersion->exam_config;
            if (($config['publication_mode'] ?? 'manual') === 'automatic') {
                abort_unless(($config['show_result'] ?? false) === true,404);
                $release = $this->individualRows($school,$owned->examVersion)->where('attempt.id',$attempt)
                    ->orderByDesc('score_revision')->first(['published.score','published.published_at']);
                abort_unless($release,404);
                return ['score'=>number_format((float)$release->score,2,'.',''),'published_at'=>$release->published_at];
            }
            $row = DB::table('exam_published_results')->where('school_id', $school)
                ->where('student_id', $actor->id)->where('exam_attempt_id', $attempt)->orderByDesc('publication_id')->first();
            abort_unless($row, 404);
            $p = DB::table('exam_result_publications')->where('school_id', $school)->where('id', $row->publication_id)->first();
            abort_unless($p, 404);
            $latest = $this->latest($school, (int) $p->exam_version_id, (int) $p->planned_revision);
            abort_unless($latest && (int) $latest->id === (int) $p->id, 404);
            $v = ExamVersion::query()->where('school_id', $school)->findOrFail($p->exam_version_id);
            abort_unless(in_array($v->exam_config['show_result'] ?? null, [true, 1, '1'], true), 404);
            try {
                $c = $this->candidate($school, (int) $p->exam_period_id, (int) $p->exam_package_id, (int) $p->exam_version_id, false);
            } catch (ValidationException | \LogicException $e) {
                abort(404);
            }
            abort_unless(hash_equals($p->publication_fingerprint, $c['fingerprint']), 404);
            $current = collect($c['rows'])->firstWhere('exam_attempt_id', $attempt);
            abort_unless($current && $current['student_id'] === (int) $actor->id
                && (int) $current['regular_score_id'] === (int) $row->regular_score_id
                && (int) ($current['response_run_id'] ?? 0) === (int) $row->response_run_id
                && $current['score_revision'] === (int) $row->score_revision
                && $current['score'] === number_format((float) $row->score, 2, '.', ''), 404);
            return ['score' => $current['score'], 'published_at' => $p->published_at];
        }, 3);
    }
}
