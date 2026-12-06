<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

\Illuminate\Support\Facades\Schedule::command('cbt:finalize-exams')
    ->everyMinute()->withoutOverlapping(10);

\Illuminate\Support\Facades\Schedule::command('cbt:evaluate-exams')
    ->everyMinute()
    ->withoutOverlapping(10);

\Illuminate\Support\Facades\Schedule::command('cbt:score-regular')
    ->everyMinute()
    ->withoutOverlapping(10);