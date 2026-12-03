<?php

namespace App\Services\Questions;

use App\Enums\QuestionCreditMethod;
use App\Enums\QuestionType;
use App\Models\QuestionVersion;
use Illuminate\Validation\ValidationException;
use LogicException;

class ObjectiveCreditService
{
    private function invalidAnswer(): never
    {
        throw ValidationException::withMessages([
            'answer' => 'Struktur jawaban tidak valid.',
        ]);
    }

    private function validKeys(mixed $keys): bool
    {
        if (! is_array($keys) || ! array_is_list($keys)) {
            return false;
        }

        foreach ($keys as $key) {
            if (! is_string($key) || $key === '') {
                return false;
            }
        }

        return count($keys) === count(array_unique($keys));
    }

    public function credit(
        QuestionVersion $version,
        array $answer
    ): float {
        $response = $version->response_config;
        $scoring = $version->scoring_config;

        $type = $version->question->type;

        if (
            ! $type->usesOptions()
            || ($response['schema_version'] ?? null) !== 1
            || ($scoring['schema_version'] ?? null) !== 1
            || ($response['type'] ?? null) !== $type->value
        ) {
            throw new LogicException(
                'Question configuration is not ready.'
            );
        }

        $methodValue = $scoring['method'] ?? null;

        $method = is_string($methodValue)
            ? QuestionCreditMethod::tryFrom($methodValue)
            : null;

        if (
            ! in_array(
                $method,
                QuestionCreditMethod::forType($type),
                true
            )
        ) {
            throw new LogicException(
                'Unsupported credit method.'
            );
        }

        $items = $response['item_keys'] ?? null;
        $targets = $response['target_keys'] ?? null;

        if (
            ! $this->validKeys($items)
            || count($items) < 2
            || ! $this->validKeys($targets)
            || array_intersect($items, $targets) !== []
        ) {
            throw new LogicException(
                'Invalid response configuration.'
            );
        }

        $storedKeys = $version->options()
            ->pluck('option_key')
            ->all();

        $expectedKeys = array_merge($items, $targets);

        sort($storedKeys);
        sort($expectedKeys);

        if ($storedKeys !== $expectedKeys) {
            throw new LogicException(
                'Stored options do not match configuration.'
            );
        }

        if (in_array($type, [
            QuestionType::SingleChoice,
            QuestionType::MultipleChoice,
        ], true)) {
            $ratio = $this->choiceRatio(
                $type,
                $items,
                $targets,
                $scoring,
                $answer
            );
        } else {
            $ratio = $this->mappedRatio(
                $type,
                $items,
                $targets,
                $scoring,
                $answer
            );
        }

        if ($ratio === 1.0) {
            return 1.0;
        }

        return match ($method) {
            QuestionCreditMethod::AllOrNothing => 0.0,

            QuestionCreditMethod::Proportional => $ratio,

            QuestionCreditMethod::HalfCredit =>
                $ratio >= 0.5 ? 0.5 : 0.0,
        };
    }

    private function choiceRatio(
        QuestionType $type,
        array $items,
        array $targets,
        array $scoring,
        array $answer
    ): float {
        $correct = $scoring['correct_option_keys'] ?? null;

        if (
            $targets !== []
            || ! $this->validKeys($correct)
            || $correct === []
            || array_diff($correct, $items) !== []
            || count($correct) >= count($items)
            || (
                $type === QuestionType::SingleChoice
                && count($correct) !== 1
            )
        ) {
            throw new LogicException(
                'Invalid choice answer key.'
            );
        }

        if (! $this->validKeys($answer)) {
            $this->invalidAnswer();
        }

        if (
            array_diff($answer, $items) !== []
            || (
                $type === QuestionType::SingleChoice
                && count($answer) > 1
            )
        ) {
            $this->invalidAnswer();
        }

        if ($answer === []) {
            return 0.0;
        }

        $truePositive = count(
            array_intersect($answer, $correct)
        );

        $falsePositive = count(
            array_diff($answer, $correct)
        );

        if ($type === QuestionType::SingleChoice) {
            return $truePositive === 1 ? 1.0 : 0.0;
        }

        $positive = count($correct);
        $negative = count($items) - $positive;

        return (float) max(
            0,
            min(
                1,
                $truePositive / $positive
                    - $falsePositive / $negative
            )
        );
    }

    private function mappedRatio(
        QuestionType $type,
        array $items,
        array $targets,
        array $scoring,
        array $answer
    ): float {
        $correct = $scoring['correct_pairs'] ?? null;

        if (
            count($targets) < 2
            || ! is_array($correct)
            || count($correct) !== count($items)
            || array_diff(array_keys($correct), $items) !== []
        ) {
            throw new LogicException(
                'Invalid mapped answer key.'
            );
        }

        foreach ($correct as $target) {
            if (! in_array($target, $targets, true)) {
                throw new LogicException(
                    'Invalid target in answer key.'
                );
            }
        }

        if (
            $type === QuestionType::Matching
            && count(array_unique($correct)) !== count($correct)
        ) {
            throw new LogicException(
                'Matching answer key contains duplicate targets.'
            );
        }

        $matched = 0;
        $usedTargets = [];

        foreach ($answer as $item => $target) {
            if (
                ! is_string($item)
                || ! in_array($item, $items, true)
                || ! is_string($target)
                || ! in_array($target, $targets, true)
            ) {
                $this->invalidAnswer();
            }

            if (
                $type === QuestionType::Matching
                && in_array($target, $usedTargets, true)
            ) {
                $this->invalidAnswer();
            }

            $usedTargets[] = $target;

            if ($correct[$item] === $target) {
                $matched++;
            }
        }

        return (float) ($matched / count($items));
    }
}