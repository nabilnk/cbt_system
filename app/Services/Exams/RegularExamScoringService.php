<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\QuestionType;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptQuestion;
use App\Models\ExamSession;
use App\Models\School;
use App\Services\Questions\QuestionCreditService;
use App\Services\Scoring\RegularScoringStrategy;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

final class RegularExamScoringService
{
    public const CREATED = 'created';
    public const UNCHANGED = 'unchanged';
    public const WAITING = 'waiting';
    public const SKIPPED = 'skipped';
    public const FAILED = 'failed';

    public function __construct(
        private readonly MainExamQuestionService $questions,
        private readonly ExamAnswerCreditService $answerCredit,
        private readonly QuestionCreditService $credit,
        private readonly RegularScoringStrategy $strategy,
    ) {}

    private function requireValid(bool $valid): void
    {
        if (!$valid) {
            throw new LogicException('Invalid regular scoring state.');
        }
    }

    private function utc(): void
    {
        $this->requireValid(config('app.timezone') === 'UTC'
            && date_default_timezone_get() === 'UTC');
    }

    private function reference(ExamAttempt $attempt): array
    {
        $session = ExamSession::query()->where('school_id', $attempt->school_id)
            ->findOrFail($attempt->exam_session_id);
        $assignment = $session->exams()->where('school_id', $attempt->school_id)
            ->where('exam_version_id', $attempt->exam_version_id)
            ->with('examVersion.examPackage')->firstOrFail();
        $version = $assignment->examVersion;
        $package = $version?->examPackage;
        $this->requireValid($version !== null && $package !== null
            && $session->status === 'scheduled'
            && (int) $version->school_id === (int) $attempt->school_id
            && (int) $package->school_id === (int) $attempt->school_id
            && (int) $package->exam_period_id === (int) $session->exam_period_id
            && $version->status === 'published' && $version->published_at !== null
            && $assignment->planned_revision === $attempt->planned_revision
            && $version->draft_revision === $attempt->planned_revision
            && $attempt->main_started_at !== null && $attempt->main_deadline_at !== null
            && $attempt->submitted_at >= $attempt->main_started_at
            && $attempt->submitted_at <= $attempt->main_deadline_at
            && $attempt->evaluated_at !== null && $attempt->evaluated_at >= $attempt->submitted_at
            && $attempt->evaluation_error_code === null);
        $attempt->setRelation('examVersion', $version);
        return $this->questions->config($attempt);
    }

    private function decimal(float $value): string
    {
        $this->requireValid(is_finite($value) && $value >= 0 && $value <= 1);
        return number_format($value, 10, '.', '');
    }

    private function essayHistory(ExamAttemptQuestion $q): Builder
    {
        return DB::table('exam_essay_grades')->where('school_id', $q->school_id)
            ->where('exam_attempt_id', $q->exam_attempt_id)
            ->where('question_version_id', $q->question_version_id);
    }

    private function item(ExamAttempt $attempt, ExamAttemptQuestion $q): ?array
    {
        // Revalidate the persisted answer with the existing authoritative adapter.
        // Never write the answer, credit, rubric or question version here.
        $expected = $this->answerCredit->evaluate($attempt, $q);
        $type = $q->questionVersion->question->type;
        $gradeId = $revision = 0;
        if ($type === QuestionType::Essay) {
            $this->requireValid($expected['status'] === ExamAttemptQuestion::PENDING_MANUAL
                && $expected['credit'] === null);
            $latest = $this->essayHistory($q)->orderByDesc('revision')->first();
            if (!$latest) {
                $this->requireValid($q->evaluation_status === ExamAttemptQuestion::PENDING_MANUAL
                    && $q->normalized_credit === null && $q->evaluated_at === null);
                return null;
            }
            $points = json_decode($latest->awarded_points, true, 512, JSON_THROW_ON_ERROR);
            $this->requireValid(is_array($points));
            $credit = $this->decimal($this->credit->gradeEssay($q->questionVersion, $points));
            $this->requireValid(($q->answer !== null || array_sum($points) === 0)
                && $this->decimal((float) $latest->normalized_credit) === $credit
                && $q->evaluated_at !== null
                && $q->evaluated_at->format('Y-m-d H:i:s') === $latest->graded_at);
            $gradeId = (int) $latest->id;
            $revision = (int) $latest->revision;
            $this->requireValid($gradeId > 0 && $revision > 0);
        } else {
            $this->requireValid($expected['status'] === ExamAttemptQuestion::EVALUATED
                && !$this->essayHistory($q)->exists());
            $credit = $expected['credit'];
            $this->requireValid($q->evaluated_at !== null
                && $q->evaluated_at->equalTo($attempt->evaluated_at));
        }
        $this->requireValid(is_string($credit)
            && $q->evaluation_status === ExamAttemptQuestion::EVALUATED
            && $q->normalized_credit === $credit && $q->evaluated_at !== null
            && $q->evaluated_at >= $attempt->evaluated_at);
        return [
            'question_version_id' => (int) $q->question_version_id,
            'type' => $type->value,
            'weight_points' => $q->weight_points,
            'credit' => $q->normalized_credit,
            'essay_grade_id' => $gradeId,
            'essay_revision' => $revision,
        ];
    }

    private function canonical(array $value): array
    {
        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }
        foreach ($value as &$item) {
            if (is_array($item)) {
                $item = $this->canonical($item);
            }
        }
        unset($item);
        return $value;
    }

    private function encode(array $value): string
    {
        return json_encode($this->canonical($value), JSON_THROW_ON_ERROR);
    }

    private function ledger(int $schoolId, int $attemptId): Builder
    {
        return DB::table('exam_regular_scores')->where('school_id', $schoolId)
            ->where('exam_attempt_id', $attemptId);
    }

    // Internal worker only. No route, student result, or authorization bypass.
    public function calculate(int $schoolId, int $attemptId): string
    {
        $this->utc();
        return DB::transaction(function () use ($schoolId, $attemptId) {
            if (!School::query()->lockForUpdate()->find($schoolId)) {
                return self::SKIPPED;
            }
            $attempt = ExamAttempt::query()->where('school_id', $schoolId)
                ->lockForUpdate()->find($attemptId);
            if (!$attempt || !$attempt->isSubmitted()
                || $attempt->evaluation_status !== ExamAttempt::EVALUATION_COMPLETED) {
                return self::SKIPPED;
            }
            $config = $this->reference($attempt);
            if (($config['scoring_mode'] ?? null) === 'response_based') {
                return self::SKIPPED;
            }
            $this->requireValid(($config['scoring_mode'] ?? null) === 'regular');
            ExamAttemptQuestion::query()->where('school_id', $schoolId)
                ->where('exam_attempt_id', $attemptId)->orderBy('id')->lockForUpdate()->get(['id']);
            $items = [];
            $waiting = false;
            foreach ($this->questions->snapshot($attempt) as $q) {
                $item = $this->item($attempt, $q);
                if ($item === null) {
                    $waiting = true;
                } else {
                    $items[] = $item;
                }
            }
            if ($waiting) {
                // Never create a partial aggregate. Existing ledger in this
                // state would indicate inconsistent data, not a valid result.
                $this->requireValid(!$this->ledger($schoolId, $attemptId)->exists());
                return self::WAITING;
            }
            usort($items, fn ($a, $b) => $a['question_version_id'] <=> $b['question_version_id']);
            $settings = array_intersect_key($config, array_flip([
                'schema_version', 'scoring_mode', 'weight_mode', 'type_weights',
            ]));
            $score = $this->strategy->calculate($settings, $items);
            $watermark = max(array_column($items, 'essay_grade_id'));
            $input = [
                'algorithm' => $this->strategy->algorithm(),
                'school_id' => $schoolId,
                'attempt_id' => $attemptId,
                'exam_version_id' => (int) $attempt->exam_version_id,
                'planned_revision' => $attempt->planned_revision,
                'config' => $settings,
                'items' => $items,
                'essay_grade_watermark' => $watermark,
            ];
            $json = $this->encode($input);
            $hash = hash('sha256', $json);
            $latest = $this->ledger($schoolId, $attemptId)->orderByDesc('revision')->first();
            $revision = 1;
            if ($latest) {
                $previous = json_decode($latest->input_snapshot, true, 512, JSON_THROW_ON_ERROR);
                $this->requireValid(is_array($previous)
                    && hash_equals($latest->input_hash, hash('sha256', $this->encode($previous)))
                    && $latest->algorithm === $this->strategy->algorithm()
                    && ($previous['algorithm'] ?? null) === $latest->algorithm
                    && ($previous['school_id'] ?? null) === $schoolId
                    && ($previous['attempt_id'] ?? null) === $attemptId
                    && ($previous['exam_version_id'] ?? null) === (int) $attempt->exam_version_id
                    && ($previous['planned_revision'] ?? null) === $attempt->planned_revision
                    && ($previous['essay_grade_watermark'] ?? null) === (int) $latest->essay_grade_watermark
                    && (int) $latest->essay_grade_watermark <= $watermark
                    && (int) $latest->revision >= 1
                    && (int) $latest->revision < 2147483647
                    && $this->strategy->calculate($previous['config'], $previous['items'])
                        === number_format((float) $latest->score, 2, '.', ''));
                if (hash_equals($latest->input_hash, $hash)) {
                    $this->publishIndividual($attempt, $config, (int) $latest->revision, $score);
                    return self::UNCHANGED;
                }
                // A published regular calculation may change only through an
                // appended essay correction, not an in-place config edit.
                $this->requireValid($this->encode($previous['config']) === $this->encode($settings)
                    && count($previous['items']) === count($items)
                    && (int) $latest->essay_grade_watermark < $watermark);
                foreach ($items as $index => $item) {
                    $old = $previous['items'][$index];
                    $this->requireValid($old['question_version_id'] === $item['question_version_id']
                        && $old['type'] === $item['type'] && $old['weight_points'] === $item['weight_points']);
                    if ($old['essay_grade_id'] === $item['essay_grade_id']) {
                        $this->requireValid($this->encode($old) === $this->encode($item));
                    } else {
                        $this->requireValid($item['type'] === QuestionType::Essay->value
                            && $item['essay_grade_id'] > $old['essay_grade_id']
                            && $item['essay_revision'] > $old['essay_revision']);
                    }
                }
                $revision = (int) $latest->revision + 1;
            }
            DB::table('exam_regular_scores')->insert([
                'school_id' => $schoolId,
                'exam_attempt_id' => $attemptId,
                'revision' => $revision,
                'algorithm' => $this->strategy->algorithm(),
                'score' => $score,
                'input_hash' => $hash,
                'input_snapshot' => $json,
                'essay_grade_watermark' => $watermark,
                'calculated_at' => now('UTC')->startOfSecond(),
            ]);
            $this->publishIndividual($attempt, $config, $revision, $score);
            return self::CREATED;
        }, 3);
    }

    private function publishIndividual(ExamAttempt $attempt, array $config, int $revision, string $score): void
    {
        if (($config['publication_mode'] ?? 'manual') !== 'automatic') {
            return;
        }
        $key = ['school_id'=>$attempt->school_id,'exam_attempt_id'=>$attempt->id,'score_revision'=>$revision];
        if (!DB::table('exam_individual_publications')->where($key)->exists()) {
            DB::table('exam_individual_publications')->insert($key + ['score'=>$score,'published_at'=>now('UTC')->startOfSecond()]);
        }
    }

    public function sweep(): array
    {
        $this->utc();
        $counts = array_fill_keys([self::CREATED, self::UNCHANGED, self::WAITING, self::SKIPPED, self::FAILED], 0);
        DB::table('exam_attempts as a')->join('exam_versions as v', function ($j) {
            $j->on('v.id', '=', 'a.exam_version_id')->on('v.school_id', '=', 'a.school_id');
        })->select('a.id as id', 'a.school_id')
            ->whereIn('a.status', [ExamAttempt::SUBMITTED, ExamAttempt::AUTO_SUBMITTED])
            ->whereNotNull('a.submitted_at')
            ->where('a.evaluation_status', ExamAttempt::EVALUATION_COMPLETED)
            ->where('v.exam_config->scoring_mode', 'regular')
            ->whereNotExists(function (Builder $q) {
                $q->selectRaw('1')->from('exam_attempt_questions as eq')
                    ->whereColumn('eq.school_id', 'a.school_id')
                    ->whereColumn('eq.exam_attempt_id', 'a.id')
                    ->where('eq.evaluation_status', ExamAttemptQuestion::PENDING_MANUAL);
            })->whereNotExists(function (Builder $q) {
                $q->selectRaw('1')->from('exam_regular_scores as rs')
                    ->whereColumn('rs.school_id', 'a.school_id')
                    ->whereColumn('rs.exam_attempt_id', 'a.id')
                    ->whereRaw('rs.essay_grade_watermark >= COALESCE((SELECT MAX(g.id) FROM exam_essay_grades g WHERE g.school_id = a.school_id AND g.exam_attempt_id = a.id), 0)');
            })->chunkById(100, function ($rows) use (&$counts) {
                foreach ($rows as $row) {
                    try {
                        $status = $this->calculate((int) $row->school_id, (int) $row->id);
                    } catch (Throwable $e) {
                        // No answer, SQL binding or exception message in worker output.
                        $status = self::FAILED;
                    }
                    $counts[$status]++;
                }
            }, 'a.id', 'id');
        return $counts;
    }
}
