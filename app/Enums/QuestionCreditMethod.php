<?php

namespace App\Enums;

enum QuestionCreditMethod: string
{
    case AllOrNothing = 'all_or_nothing';
    case Proportional = 'proportional';
    case HalfCredit = 'half_credit';

    public function label(): string
    {
        return match ($this) {
            self::AllOrNothing => 'All or Nothing',
            self::Proportional => 'Kredit Proporsional',
            self::HalfCredit => 'Half Credit',
        };
    }

    public static function forType(QuestionType $type): array
    {
        return match ($type) {
            QuestionType::SingleChoice => [
                self::AllOrNothing,
            ],

            QuestionType::MultipleChoice,
            QuestionType::Categorical,
            QuestionType::Matching => self::cases(),

            default => [],
        };
    }
}