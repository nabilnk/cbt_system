<?php

namespace App\Services\Questions;

use App\Models\Question;
use App\Models\QuestionVersion;

class DraftRevision
{
    public const FIELD = '_draft_revision';
    public const CONTEXT = 'cbt.question_revision';

    public static function token(QuestionVersion $version): string
    {
        return $version->id.':'.(int) $version->draft_revision;
    }

    public static function assertToken(QuestionVersion $version, string $expected): void
    {
        abort_unless(hash_equals(self::token($version), $expected), 409,
            'Soal telah berubah. Muat ulang halaman sebelum menyimpan.');
    }

    public static function check(Question $question, QuestionVersion $version): void
    {
        if (! app()->bound('request')) { return; }
        $context = request()->attributes->get(self::CONTEXT);
        if ($context === null) { return; } // trusted internal service, e.g. import
        abort_unless($context['question'] === (int) $question->id, 409,
            'Soal telah berubah. Muat ulang halaman.');
        self::assertToken($version, $context['token']);
    }

    public static function advance(QuestionVersion $version): void
    {
        $version->draft_revision = (int) $version->draft_revision + 1;
        $version->save();
    }
}