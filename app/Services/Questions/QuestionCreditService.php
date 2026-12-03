<?php

namespace App\Services\Questions;

use App\Enums\QuestionType;
use App\Models\QuestionVersion;
use Illuminate\Validation\ValidationException;
use LogicException;

class QuestionCreditService
{
    public function __construct(
        private readonly ObjectiveCreditService $objective,
        private readonly WrittenCreditService $written
    ) {}

    public function credit(QuestionVersion $version, array|string|null $answer): ?float
    {
        $type = $version->question->type;
        if ($type->usesOptions()) {
            if ($answer !== null && ! is_array($answer)) {
                throw ValidationException::withMessages(['answer' => 'Format jawaban objektif tidak valid.']);
            }
            return $this->objective->credit($version, $answer ?? []);
        }
        if ($answer !== null && ! is_string($answer)) {
            throw ValidationException::withMessages(['answer' => 'Jawaban harus berupa teks.']);
        }
        return match ($type) {
            QuestionType::ShortAnswer => $this->written->shortAnswerCredit($version, $answer),
            QuestionType::Essay => $this->written->pendingEssayCredit($version, $answer),
            default => throw new LogicException('Unsupported question type.'),
        };
    }

    public function gradeEssay(QuestionVersion $version, array $awardedPoints): float
    {
        return $this->written->essayCredit($version, $awardedPoints);
    }
}