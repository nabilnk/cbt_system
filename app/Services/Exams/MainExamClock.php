<?php
namespace App\Services\Exams;
use App\Models\{ExamAttempt,ExamSession};
class MainExamClock
{
    // Called after PracticeClock, under the existing school lock.
    public function assertState(ExamAttempt $a,ExamSession $session,int $minutes): void
    {
    if ($a->status!==ExamAttempt::IN_PROGRESS) {
            abort_unless($a->main_started_at===null && $a->main_deadline_at===null
                && $a->main_revision===0 && $a->current_position===0,409,'Status ujian utama tidak konsisten.');
            return;
        }
        $start=$a->main_started_at; $deadline=$a->main_deadline_at;
        abort_unless($a->submitted_at===null && $start && $deadline && $a->practice_finished_at
            && $minutes>=1 && $minutes<=480 && $start >= $a->practice_finished_at
            && $start >= $session->starts_at && $start <= now('UTC')
            && $deadline->equalTo($start->addMinutes($minutes)) && $deadline <= $session->ends_at
            && $a->main_revision>=1 && $a->current_position>=1,409,'Timer ujian utama tidak konsisten.');
    }
}