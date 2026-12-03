<?php

namespace App\Enums;

enum QuestionType: string
{
    case SingleChoice = 'single_choice';
    case MultipleChoice = 'multiple_choice';
    case Categorical = 'categorical';
    case Matching = 'matching';
    case ShortAnswer = 'short_answer';
    case Essay = 'essay';

    public function label(): string
    {
        return match ($this) {
            self::SingleChoice => 'Pilihan Ganda',
            self::MultipleChoice => 'Pilihan Ganda Kompleks',
            self::Categorical => 'Pilihan Ganda Kategori',
            self::Matching => 'Menjodohkan',
            self::ShortAnswer => 'Isian Singkat',
            self::Essay => 'Uraian',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SingleChoice =>
                'Satu pilihan jawaban yang benar.',

            self::MultipleChoice =>
                'Satu atau lebih pilihan jawaban yang benar.',

            self::Categorical =>
                'Kategori jawaban untuk setiap pernyataan.',

            self::Matching =>
                'Memasangkan item dengan pasangan yang sesuai.',

            self::ShortAnswer =>
                'Jawaban singkat berupa teks atau angka.',

            self::Essay =>
                'Jawaban uraian yang dinilai menggunakan rubrik.',
        };
    }

    public function usesOptions(): bool
    {
        return match ($this) {
            self::SingleChoice,
            self::MultipleChoice,
            self::Categorical,
            self::Matching => true,

            self::ShortAnswer,
            self::Essay => false,
        };
    }
}