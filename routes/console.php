<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('cbt:purge-expired-token-ciphertext', function () {
    \App\Models\ExamSession::query()->whereNotNull('token_ciphertext')
        ->where('token_expires_at','<=',now('UTC'))->update(['token_ciphertext'=>null]);
})->purpose('Bersihkan salinan terenkripsi token kedaluwarsa');

\Illuminate\Support\Facades\Schedule::command('cbt:purge-expired-token-ciphertext')->hourly()->withoutOverlapping();

\Illuminate\Support\Facades\Schedule::command('cbt:finalize-exams')
    ->everyMinute()->withoutOverlapping(10);

\Illuminate\Support\Facades\Schedule::command('cbt:evaluate-exams')
    ->everyMinute()
    ->withoutOverlapping(10);

\Illuminate\Support\Facades\Schedule::command('cbt:score-regular')
    ->everyMinute()
    ->withoutOverlapping(10);
