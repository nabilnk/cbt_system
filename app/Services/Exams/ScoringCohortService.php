<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Models\ExamAttempt;
use App\Models\ExamAttemptQuestion;
use App\Models\ExamPackage;
use App\Models\ExamPeriod;
use App\Models\ExamSession;
use App\Models\ExamVersion;
use App\Models\School;
use Illuminate\Support\Facades\DB;
use LogicException;

final class ScoringCohortService
{
    public const READY = 'ready';
    public const WAITING_SESSIONS = 'waiting_sessions';
    public const WAITING_COMPLETION = 'waiting_completion';
    public const WAITING_EVALUATION = 'waiting_evaluation';
    public const WAITING_MANUAL = 'waiting_manual';
    public const NO_ELIGIBLE = 'no_eligible';
    public const MAX_SESSIONS = 100;
    public const MAX_ROSTER = 2000;
    public const MAX_CELLS = 200000;

    public function __construct(
        private readonly MainExamQuestionService $questions,
        private readonly CohortItemReader $items,
    ) {}

    private function check(bool $condition): void
    {
        if (!$condition) {
            throw new LogicException('Invalid or unsupported cohort state.');
        }
    }

    private function result(string $status, array $summary, ?array $manifest = null): array
    {
        return [
            'status' => $status,
            'summary' => $summary,
            'manifest' => $manifest,
            'fingerprint' => $manifest === null ? null : hash('sha256', json_encode($manifest, JSON_THROW_ON_ERROR)),
        ];
    }

    public function inspect(int $schoolId, int $periodId, int $packageId, int $versionId): array
    {
        $this->check(min($schoolId, $periodId, $packageId, $versionId) > 0
            && config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC');
        return DB::transaction(function () use ($schoolId, $periodId, $packageId, $versionId) {
            School::query()->lockForUpdate()->findOrFail($schoolId);
            ExamPeriod::query()->where('school_id', $schoolId)->findOrFail($periodId);
            $package = ExamPackage::query()->where('school_id', $schoolId)
                ->where('exam_period_id', $periodId)->findOrFail($packageId);
            $version = ExamVersion::query()->where('school_id', $schoolId)
                ->where('exam_package_id', $package->id)->findOrFail($versionId);
            $this->check($version->status === 'published' && $version->published_at !== null);
            $key = [
                'school_id' => $schoolId, 'exam_period_id' => $periodId,
                'exam_package_id' => $packageId, 'exam_version_id' => $versionId,
                'planned_revision' => $version->draft_revision,
            ];
            $reference = new ExamAttempt();
            $reference->forceFill(['school_id' => $schoolId, 'exam_version_id' => $versionId]);
            $reference->setRelation('examVersion', $version);
            $config = $this->questions->config($reference);
            $this->check(in_array($config['scoring_mode'] ?? null, ['regular', 'response_based'], true));
            $columns = [];
            foreach ($this->questions->assignments($reference) as $assignment) {
                $columns[] = [
                    'question_version_id' => (int) $assignment->question_version_id,
                    'type' => $assignment->questionVersion->question->type->value,
                    'weight_points' => $assignment->weight_points,
                ];
            }
            usort($columns, fn ($a, $b) => $a['question_version_id'] <=> $b['question_version_id']);
            $sessionQuery = ExamSession::query()->where('school_id', $schoolId)
                ->whereHas('exams', fn ($q) => $q->where('school_id', $schoolId)->where('exam_version_id', $versionId));
            $this->check((clone $sessionQuery)->count() <= self::MAX_SESSIONS);
            $sessions = $sessionQuery->orderBy('id')->get();
            $summary = ['scheduled_sessions' => 0, 'draft_sessions' => 0, 'cancelled_sessions' => 0,
                'open_sessions' => 0, 'items' => count($columns), 'roster' => null,
                'not_started' => null, 'waiting_completion' => null, 'waiting_evaluation' => null,
                'waiting_manual' => null, 'eligible' => null];
            if (($config['publication_mode'] ?? null) === 'cohort') {
                $closure = app(ScoringCohortClosure::class);
                $closed = $closure->records($schoolId,[$versionId])->first();
                if (!$closed) {
                    return $this->result(self::WAITING_SESSIONS, $summary);
                }
                $manifest = json_decode($closed->manifest,true,512,JSON_THROW_ON_ERROR);
                $current = $closure->manifest($schoolId,$versionId);
                $this->check(($manifest['sessions'] ?? null) === $current['sessions'] && ($manifest['members'] ?? null) === $current['members']);
            }
            $scheduled = [];
            $sessionManifest = [];
            $now = now('UTC');
            foreach ($sessions as $s) {
                $this->check((int) $s->exam_period_id === $periodId);
                if ($s->status === 'cancelled') {
                    $summary['cancelled_sessions']++;
                    continue;
                }
                if ($s->status === 'draft') {
                    $summary['draft_sessions']++;
                    continue;
                }
                $this->check($s->status === 'scheduled' && $s->starts_at < $s->ends_at);
                $assignment = $s->exams()->where('school_id', $schoolId)->where('exam_version_id', $versionId)->sole();
                $this->check($assignment->planned_revision === $version->draft_revision);
                $scheduled[(int) $s->id] = $s;
                $summary['scheduled_sessions']++;
                if ($s->ends_at > $now) {
                    $summary['open_sessions']++;
                }
                $sessionManifest[] = ['session_id' => (int) $s->id,
                    'starts_at' => $s->starts_at->format('Y-m-d H:i:s'),
                    'ends_at' => $s->ends_at->format('Y-m-d H:i:s')];
            }
            $attemptQuery = ExamAttempt::query()->where('school_id', $schoolId)->where('exam_version_id', $versionId)
                ->whereNotExists(function ($query) {
                    $query->selectRaw('1')->from('exam_session_participants as withdrawn')
                        ->whereColumn('withdrawn.school_id', 'exam_attempts.school_id')
                        ->whereColumn('withdrawn.exam_session_id', 'exam_attempts.exam_session_id')
                        ->whereColumn('withdrawn.student_id', 'exam_attempts.student_id')
                        ->whereNotNull('withdrawn.withdrawn_at');
                });
            $this->check(!(clone $attemptQuery)->whereNotIn('exam_session_id', array_keys($scheduled))->exists());
            if ($summary['open_sessions'] > 0 || $summary['draft_sessions'] > 0) {
                return $this->result(self::WAITING_SESSIONS, $summary);
            }
            $rosterQuery = DB::table('exam_session_participants')->where('school_id', $schoolId)
                ->whereNull('withdrawn_at')
                ->whereIn('exam_session_id', array_keys($scheduled));
            $count = (clone $rosterQuery)->count();
            $this->check($count <= self::MAX_ROSTER && $count * count($columns) <= self::MAX_CELLS);
            $this->check((clone $attemptQuery)->count() <= $count);
            $roster = $rosterQuery->orderBy('student_id')->orderBy('exam_session_id')->get();
            $attempts = $attemptQuery->orderBy('id')->get()->keyBy(fn ($a) => $a->exam_session_id.':'.$a->student_id);
            $summary['roster'] = $count;
            foreach (['not_started', 'waiting_completion', 'waiting_evaluation', 'waiting_manual', 'eligible'] as $field) {
                $summary[$field] = 0;
            }
            $seen = [];
            $members = [];
            $responses = [];
            foreach ($roster as $r) {
                $studentId = (int) $r->student_id;
                $sessionId = (int) $r->exam_session_id;
                $this->check(!isset($seen[$studentId]));
                $seen[$studentId] = true;
                $s = $scheduled[$sessionId];
                $a = $attempts->pull($sessionId.':'.$studentId);
                $member = ['student_id' => $studentId, 'session_id' => $sessionId,
                    'school_class_id' => $r->school_class_id === null ? null : (int) $r->school_class_id,
                    'attempt_id' => $a ? (int) $a->id : null];
                if ($a) {
                    $this->check($a->planned_revision === $version->draft_revision);
                }
                if (!$a || in_array($a->status, [ExamAttempt::PREPARED, ExamAttempt::PRACTICE_COMPLETED], true)) {
                    if ($a) {
                        $this->check($a->main_started_at === null && $a->main_deadline_at === null
                            && $a->submitted_at === null && $a->evaluation_status === null
                            && !ExamAttemptQuestion::query()->where('school_id', $schoolId)->where('exam_attempt_id', $a->id)->exists());
                    }
                    $state = 'not_started';
                } elseif (in_array($a->status, [ExamAttempt::PRACTICE, ExamAttempt::IN_PROGRESS], true)) {
                    $this->check($a->submitted_at === null && $a->evaluation_status === null);
                    $state = 'waiting_completion';
                } else {
                    $this->check($a->isSubmitted() && $a->main_started_at !== null && $a->main_deadline_at !== null
                        && $a->main_started_at >= $s->starts_at
                        && ($s->isFlexible() ? $a->main_started_at < $s->ends_at : $a->main_deadline_at <= $s->ends_at)
                        && $a->submitted_at >= $a->main_started_at && $a->submitted_at <= $a->main_deadline_at);
                    if ($a->evaluation_status !== ExamAttempt::EVALUATION_COMPLETED) {
                        $this->check(in_array($a->evaluation_status, [null, ExamAttempt::EVALUATION_PENDING, ExamAttempt::EVALUATION_FAILED], true));
                        $state = 'waiting_evaluation';
                    } else {
                        $this->check($a->evaluated_at !== null && $a->evaluated_at >= $a->submitted_at
                            && $a->evaluated_at <= $now && $a->evaluation_error_code === null);
                        $a->setRelation('examVersion', $version);
                        $cells = [];
                        $pending = false;
                        foreach ($this->questions->snapshot($a) as $q) {
                            $cell = $this->items->read($a, $q);
                            if ($cell === null) {
                                $pending = true;
                            } else {
                                $this->check($q->evaluated_at <= $now);
                                $cells[] = $cell;
                            }
                        }
                        if ($pending) {
                            $state = 'waiting_manual';
                        } else {
                            usort($cells, fn ($x, $y) => $x['question_version_id'] <=> $y['question_version_id']);
                            $this->check(array_column($cells, 'question_version_id') === array_column($columns, 'question_version_id'));
                            $state = 'eligible';
                            $responses[] = ['attempt_id' => (int) $a->id, 'cells' => $cells];
                        }
                    }
                }
                $summary[$state]++;
                $members[] = $member + ['state' => $state];
            }
            $this->check($attempts->isEmpty());
            foreach (['waiting_completion' => self::WAITING_COMPLETION, 'waiting_evaluation' => self::WAITING_EVALUATION,
                'waiting_manual' => self::WAITING_MANUAL] as $field => $status) {
                if ($summary[$field] > 0) {
                    return $this->result($status, $summary);
                }
            }
            if ($summary['eligible'] === 0) {
                return $this->result(self::NO_ELIGIBLE, $summary);
            }
            return $this->result(self::READY, $summary, [
                'schema_version' => 1, 'key' => $key, 'scoring_mode' => $config['scoring_mode'],
                'sessions' => $sessionManifest, 'columns' => $columns,
                'members' => $members, 'responses' => $responses,
            ]);
        }, 3);
    }
}
