<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\QuestionType;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptQuestion;
use App\Services\Questions\QuestionCreditService;
use LogicException;

class ExamAnswerCreditService
{
    public function __construct(
        private readonly MainExamQuestionService $questions,
        private readonly QuestionCreditService $credit,
    ) {
    }

    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonical($item);
        }

        return $value;
    }

    private function requireValid(bool $valid): void
    {
        if (! $valid) {
            throw new LogicException(
                'Invalid stored examination answer.'
            );
        }
    }

    public function evaluate(
        ExamAttempt $attempt,
        ExamAttemptQuestion $question
    ): array {
        $version = $question->questionVersion;
        $type = $version->question->type;

        $this->requireValid(
            (int) $question->school_id === (int) $attempt->school_id
            && (int) $question->exam_attempt_id === (int) $attempt->id
            && (int) $version->school_id === (int) $attempt->school_id
        );

        // Detect malformed stored JSON instead of silently treating it
        // as an unanswered question.
        $raw = $question->getRawOriginal('answer');

        $stored = $raw === null
            ? null
            : json_decode(
                $raw,
                true,
                512,
                JSON_THROW_ON_ERROR
            );

        $this->requireValid(
            $stored === null
            || is_array($stored)
            || is_string($stored)
        );

        $this->requireValid(
            $question->saved_at !== null
            || ($stored === null && ! $question->flagged)
        );

        if ($question->saved_at !== null) {
            $this->requireValid(
                $question->saved_at >= $attempt->main_started_at
                && $question->saved_at < $attempt->main_deadline_at
                && $question->saved_at <= $attempt->submitted_at
            );
        }

        $input = $stored;

        // Single choice is persisted as a one-element array,
        // while the existing request normalizer expects a scalar.
        if ($type === QuestionType::SingleChoice && $stored !== null) {
            $this->requireValid(
                is_array($stored)
                && array_is_list($stored)
                && count($stored) === 1
                && is_string($stored[0])
            );

            $input = $stored[0];
        }

        $normalized = $this->questions->normalize(
            $question,
            $input
        );

        $this->requireValid(
            $this->canonical($stored)
            === $this->canonical($normalized)
        );

        // Existing algorithms remain authoritative.
        $result = $this->credit->credit(
            $version,
            $stored
        );

        if ($type === QuestionType::Essay) {
            $this->requireValid($result === null);

            return [
                'status' => ExamAttemptQuestion::PENDING_MANUAL,
                'credit' => null,
            ];
        }

        $this->requireValid(
            $result !== null
            && is_finite($result)
            && $result >= 0.0
            && $result <= 1.0
        );

        return [
            'status' => ExamAttemptQuestion::EVALUATED,
            'credit' => number_format(
                $result,
                10,
                '.',
                ''
            ),
        ];
    }
}