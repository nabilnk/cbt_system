<?php
namespace App\Services\Exams;
use App\Models\{ExamAttempt,ExamSession};

class PracticeClock
{
    // All callers hold the school lock; UTC is required by admission.
    public function assertState(ExamAttempt $a, ExamSession $session, int $minutes): void
    {
        abort_unless($a->submitted_at === null && $a->practice_revision >= 0,409,'Status latihan tidak konsisten.');
        $start=$a->practice_started_at;
        $deadline=$a->practice_deadline_at;
        $finish=$a->practice_finished_at;
        $reason=$a->practice_finish_reason;
        if ($a->status===ExamAttempt::PREPARED) {
            abort_unless(!$start && !$deadline && !$finish && $reason===null && $a->practice_revision===0,409,'Status persiapan tidak konsisten.');
            return;
        }
        if ($minutes===0) {
            abort_unless($a->status===ExamAttempt::IN_PROGRESS && $start && $deadline && $finish
                && $start->equalTo($deadline) && $start->equalTo($finish) && $reason==='skipped'
                && $a->practice_revision===2 && $start >= $a->prepared_at && $start >= $session->starts_at
                && $start <= now('UTC') && $start <= $session->ends_at,409,'Status latihan nonaktif tidak konsisten.');
            return;
        }
        abort_unless(in_array($a->status,[ExamAttempt::PRACTICE,ExamAttempt::PRACTICE_COMPLETED,ExamAttempt::IN_PROGRESS],true)
            && $start && $deadline && $minutes>=1 && $minutes<=60
            && $start >= $a->prepared_at && $start >= $session->starts_at && $start <= now('UTC')
            && $deadline->equalTo($start->addMinutes($minutes))
            && ($session->isFlexible() ? $start < $session->ends_at : $deadline <= $session->ends_at)
            && $a->practice_revision>=1,409,'Timer latihan tidak konsisten.');
        if ($a->status===ExamAttempt::PRACTICE) {
            abort_unless(!$finish && $reason===null,409,'Status latihan tidak konsisten.');
        } else {
            abort_unless($finish && $finish >= $start && $finish <= $deadline && $finish <= now('UTC')
                && (($reason==='manual' && $finish < $deadline) || ($reason==='timeout' && $finish->equalTo($deadline)))
                && $a->practice_revision>=2,409,'Penyelesaian latihan tidak konsisten.');
        }
    }
}
