<?php

namespace App\Services\Questions;

use App\Enums\QuestionType;
use App\Models\QuestionVersion;
use Illuminate\Validation\ValidationException;
use LogicException;

class WrittenCreditService
{
    public const SHORT_MAX_LENGTH = 1000;
    public const ESSAY_MAX_LENGTH = 20000;

    public function normalize(string $value, bool $caseSensitive): string
    {
        $value = trim(preg_replace('/[\s\p{Z}]+/u', ' ', $value) ?? $value);
        return $caseSensitive ? $value : mb_strtolower($value, 'UTF-8');
    }

    private function invalidAnswer(string $message): never
    {
        throw ValidationException::withMessages(['answer' => $message]);
    }

    private function configuration(
        QuestionVersion $version, QuestionType $type, string $method, int $maxLength
    ): array {
        $response = $version->response_config;
        $scoring = $version->scoring_config;

        if (! is_array($response) || ! is_array($scoring)
            || $version->question->type !== $type
            || ($response['schema_version'] ?? null) !== 1
            || ($response['type'] ?? null) !== $type->value
            || ($response['max_length'] ?? null) !== $maxLength
            || ($scoring['schema_version'] ?? null) !== 1
            || ($scoring['method'] ?? null) !== $method
            || $version->options()->exists()) {
            throw new LogicException('Invalid written question configuration.');
        }

        return $scoring;
    }

    public function shortAnswerCredit(QuestionVersion $version, ?string $answer): float
    {
        $scoring = $this->configuration(
            $version, QuestionType::ShortAnswer, 'accepted_answers', self::SHORT_MAX_LENGTH
        );
        $caseSensitive = $scoring['case_sensitive'] ?? null;
        $alternatives = $scoring['accepted_answers'] ?? null;

        if (! is_bool($caseSensitive) || ! is_array($alternatives)
            || ! array_is_list($alternatives) || count($alternatives) < 1
            || count($alternatives) > 10) {
            throw new LogicException('Invalid accepted answer configuration.');
        }

        $accepted = [];
        $hasFullCredit = false;

        foreach ($alternatives as $alternative) {
            $text = $alternative['text'] ?? null;
            $percent = $alternative['credit_percent'] ?? null;
            if (! is_string($text) || mb_strlen($text) > self::SHORT_MAX_LENGTH
                || ! is_int($percent) || $percent < 1 || $percent > 100) {
                throw new LogicException('Invalid accepted answer.');
            }
            $normalized = $this->normalize($text, $caseSensitive);
            if ($normalized === '' || array_key_exists($normalized, $accepted)) {
                throw new LogicException('Empty or duplicate accepted answer.');
            }
            $accepted[$normalized] = $percent;
            $hasFullCredit = $hasFullCredit || $percent === 100;
        }

        if (! $hasFullCredit) {
            throw new LogicException('At least one full-credit answer is required.');
        }

        $answer ??= '';
        if (mb_strlen($answer) > self::SHORT_MAX_LENGTH) {
            $this->invalidAnswer('Jawaban isian singkat terlalu panjang.');
        }
        $normalized = $this->normalize($answer, $caseSensitive);
        return $normalized === '' ? 0.0 : (float) (($accepted[$normalized] ?? 0) / 100);
    }

    private function essayCriteria(QuestionVersion $version): array
    {
        $scoring = $this->configuration(
            $version, QuestionType::Essay, 'manual_rubric', self::ESSAY_MAX_LENGTH
        );
        $criteria = $scoring['criteria'] ?? null;
        if (! is_array($criteria) || ! array_is_list($criteria)
            || count($criteria) < 1 || count($criteria) > 10) {
            throw new LogicException('Invalid essay rubric configuration.');
        }

        $result = [];
        $seen = [];
        foreach ($criteria as $index => $criterion) {
            $key = $criterion['key'] ?? null;
            $description = $criterion['description'] ?? null;
            $maximum = $criterion['max_points'] ?? null;
            if ($key !== sprintf('criterion_%02d', $index + 1)
                || ! is_string($description) || mb_strlen($description) > 500
                || ! is_int($maximum) || $maximum < 1 || $maximum > 100) {
                throw new LogicException('Invalid essay rubric criterion.');
            }
            $normalized = $this->normalize($description, false);
            if ($normalized === '' || in_array($normalized, $seen, true)) {
                throw new LogicException('Empty or duplicate rubric criterion.');
            }
            $seen[] = $normalized;
            $result[$key] = $maximum;
        }
        return $result;
    }

    public function pendingEssayCredit(QuestionVersion $version, ?string $answer): ?float
    {
        $this->essayCriteria($version);
        if ($answer !== null && mb_strlen($answer) > self::ESSAY_MAX_LENGTH) {
            $this->invalidAnswer('Jawaban uraian terlalu panjang.');
        }
        return null;
    }

    public function essayCredit(QuestionVersion $version, array $awardedPoints): float
    {
        $criteria = $this->essayCriteria($version);
        if (count($awardedPoints) !== count($criteria)
            || array_diff(array_keys($awardedPoints), array_keys($criteria)) !== []) {
            throw ValidationException::withMessages(['points' => 'Seluruh kriteria wajib dinilai.']);
        }
        foreach ($criteria as $key => $maximum) {
            $points = $awardedPoints[$key];
            if (! is_int($points) || $points < 0 || $points > $maximum) {
                throw ValidationException::withMessages([
                    "points.$key" => "Poin harus berupa bilangan bulat antara 0 dan $maximum.",
                ]);
            }
        }
        return (float) (array_sum($awardedPoints) / array_sum($criteria));
    }
}