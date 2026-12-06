<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\QuestionType;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptQuestion;
use App\Services\Questions\QuestionCreditService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use LogicException;

final class CohortItemReader
{
    public function __construct(
        private readonly ExamAnswerCreditService $answerCredit,
        private readonly QuestionCreditService $credit,
    ) {}

    private function requireValid(bool $valid): void
    {
        if (!$valid) {
            throw new LogicException('Invalid cohort item state.');
        }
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

    public function read(ExamAttempt $attempt, ExamAttemptQuestion $q): ?array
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
            'blank' => $q->answer === null,
        ];
    }

}