<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\QuestionType;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptQuestion;
use App\Models\School;
use App\Models\User;
use App\Services\Questions\QuestionCreditService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EssayGradingService
{
    public function __construct(
        private readonly EssayGradingAccess $access,
        private readonly MainExamQuestionService $questions,
        private readonly PracticeQuestionService $content,
        private readonly ExamAnswerCreditService $answerCredit,
        private readonly QuestionCreditService $credit,
    ) {}

    private function history(ExamAttemptQuestion $question): Builder
    {
        return DB::table('exam_essay_grades')
            ->where('exam_essay_grades.school_id', $question->school_id)
            ->where('exam_essay_grades.exam_attempt_id', $question->exam_attempt_id)
            ->where('exam_essay_grades.question_version_id', $question->question_version_id);
    }

    private function essays(ExamAttempt $attempt): Collection
    {
        return $this->questions->snapshot($attempt)->filter(
            fn ($q) => $q->questionVersion->question->type === QuestionType::Essay
        )->values();
    }

    private function essay(Collection $rows, int $versionId): ExamAttemptQuestion
    {
        $question = $rows->first(fn ($q) => (int) $q->question_version_id === $versionId);
        abort_unless($question, 404);
        return $question;
    }

    private function formatCredit(float $value): string
    {
        abort_unless(is_finite($value) && $value >= 0 && $value <= 1, 409);
        return number_format($value, 10, '.', '');
    }

    private function current(ExamAttempt $attempt, ExamAttemptQuestion $question): array
    {
        // Reuse stored-answer validation, including the pinned rubric.
        try {
            $result = $this->answerCredit->evaluate($attempt, $question);
        } catch (LogicException|ValidationException|\JsonException $e) {
            abort(409, 'Jawaban atau rubrik memerlukan pemeriksaan.');
        }
        abort_unless($result['status'] === ExamAttemptQuestion::PENDING_MANUAL && $result['credit'] === null, 409);
        $latest = $this->history($question)->orderByDesc('revision')->first();
        if (!$latest) {
            abort_unless($question->evaluation_status === ExamAttemptQuestion::PENDING_MANUAL
                && $question->normalized_credit === null && $question->evaluated_at === null, 409);
            return ['revision' => 0, 'points' => []];
        }
        try {
            $points = json_decode($latest->awarded_points, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($points)) {
                throw new LogicException('Invalid grading history.');
            }
            $expected = $this->formatCredit($this->credit->gradeEssay($question->questionVersion, $points));
        } catch (LogicException|ValidationException|\JsonException $e) {
            abort(409, 'Riwayat koreksi memerlukan pemeriksaan.');
        }
        abort_unless($question->evaluation_status === ExamAttemptQuestion::EVALUATED
            && $question->normalized_credit === $expected
            && $this->formatCredit((float) $latest->normalized_credit) === $expected
            && $question->evaluated_at !== null
            && $question->evaluated_at->format('Y-m-d H:i:s') === $latest->graded_at
            && (int) $latest->revision >= 1, 409, 'Riwayat koreksi tidak konsisten.');
        return ['revision' => (int) $latest->revision, 'points' => $points];
    }

    private function attempt(User $actor, int $id): ExamAttempt
    {
        return ExamAttempt::query()->where('school_id', $actor->school_id)->findOrFail($id);
    }

    public function show(User $actor, int $id, string $prefix): array
    {
        $record = $this->access->record($actor, $id);
        $attempt = $this->attempt($actor, $id);
        $rows = [];
        foreach ($this->essays($attempt) as $question) {
            $current = $this->current($attempt, $question);
            $version = $question->questionVersion;
            $preview = $this->content->project($version, $id, $question->answer, $prefix.'media');
            $history = $this->history($question)
                ->join('users as grader', function ($j) {
                    $j->on('grader.id', '=', 'exam_essay_grades.actor_id')
                        ->on('grader.school_id', '=', 'exam_essay_grades.school_id');
                })->orderByDesc('revision')->limit(10)
                ->get(['exam_essay_grades.revision', 'exam_essay_grades.awarded_points',
                    'exam_essay_grades.reason', 'exam_essay_grades.graded_at', 'grader.name as grader_name']);
            $rows[] = [
                'version_id' => (int) $version->id,
                'position' => $question->position,
                'prompt_html' => $preview['prompt_html'],
                'stimulus_html' => $preview['stimulus_html'],
                'answer' => $question->answer,
                'guidance' => $version->scoring_config['guidance'] ?? null,
                'criteria' => $version->scoring_config['criteria'],
                'revision' => $current['revision'],
                'points' => $current['points'],
                'history' => $history,
            ];
        }
        abort_if($rows === [], 404);
        return compact('record', 'rows');
    }

    public function media(User $actor, int $id, int $versionId, int $mediaId): StreamedResponse
    {
        $this->access->record($actor, $id);
        $attempt = $this->attempt($actor, $id);
        $question = $this->essay($this->essays($attempt), $versionId);
        return $this->questions->media($question, $mediaId);
    }

    public function grade(User $actor, int $id, int $versionId, array $data): void
    {
        $this->access->actor($actor);
        DB::transaction(function () use ($actor, $id, $versionId, $data) {
            School::query()->lockForUpdate()->findOrFail($actor->school_id);
            $fresh = $this->access->actor($actor);
            $this->access->record($fresh, $id);
            $attempt = ExamAttempt::query()->where('school_id', $fresh->school_id)->lockForUpdate()->findOrFail($id);
            ExamAttemptQuestion::query()->where('school_id', $fresh->school_id)
                ->where('exam_attempt_id', $id)->orderBy('id')->lockForUpdate()->get(['id']);
            $question = $this->essay($this->essays($attempt), $versionId);
            $current = $this->current($attempt, $question);
            abort_unless($current['revision'] === (int) $data['revision'], 409,
                'Koreksi telah berubah. Muat ulang halaman sebelum menyimpan.');

            $points = [];
            foreach ($data['points'] as $key => $value) {
                // HTML form values are strings; reject non-integer representations before conversion.
                if ((!is_int($value) && !is_string($value)) || !preg_match('/^(0|[1-9][0-9]{0,2})$/D', (string) $value)) {
                    throw ValidationException::withMessages(['points' => 'Poin harus berupa bilangan bulat.']);
                }
                $points[$key] = (int) $value;
            }
            $normalized = $this->formatCredit($this->credit->gradeEssay($question->questionVersion, $points));
            if ($question->answer === null && array_sum($points) !== 0) {
                throw ValidationException::withMessages(['points' => 'Jawaban kosong harus diberi nol pada seluruh kriteria.']);
            }
            $reason = trim($data['reason'] ?? '');
            if ($current['revision'] > 0 && $reason === '') {
                throw ValidationException::withMessages(['reason' => 'Alasan koreksi ulang wajib diisi.']);
            }
            if ($current['revision'] > 0 && $current['points'] == $points) {
                throw ValidationException::withMessages(['points' => 'Poin tidak berubah. Tidak ada koreksi baru untuk disimpan.']);
            }
            $now = now('UTC')->startOfSecond();
            DB::table('exam_essay_grades')->insert([
                'school_id' => $fresh->school_id,
                'exam_attempt_id' => $id,
                'question_version_id' => $versionId,
                'actor_id' => $fresh->id,
                'revision' => $current['revision'] + 1,
                'awarded_points' => json_encode($points, JSON_THROW_ON_ERROR),
                'normalized_credit' => $normalized,
                'reason' => $reason === '' ? null : $reason,
                'graded_at' => $now,
            ]);
            $question->evaluation_status = ExamAttemptQuestion::EVALUATED;
            $question->normalized_credit = $normalized;
            $question->evaluated_at = $now;
            $question->timestamps = false;
            $question->save();
        }, 3);
    }
}