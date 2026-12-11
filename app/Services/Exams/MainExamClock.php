<?php
namespace App\Services\Exams;
use App\Models\{ExamAttempt,ExamSession};
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;
class MainExamClock
{
    // Called after PracticeClock, under the existing school lock.
    public function assertState(ExamAttempt $a,ExamSession $session,int $minutes): void
    {
        if ($a->status!==ExamAttempt::IN_PROGRESS) {
            abort_unless($a->main_started_at===null && $a->main_deadline_at===null
                && $a->main_revision===0 && $a->current_position===0 && (int)($a->extra_minutes??0)===0,409,'Status ujian utama tidak konsisten.');
            return;
        }
        $start=$a->main_started_at; $deadline=$a->main_deadline_at;
        $extra=(int)($a->extra_minutes??0);
        abort_unless($a->submitted_at===null && $start && $deadline && $a->practice_finished_at
            && $minutes>=1 && $minutes<=480 && $start >= $a->practice_finished_at
            && $start >= $session->starts_at && $start <= now('UTC')
            && $extra>=0 && $extra<=30 && $deadline->equalTo($start->addMinutes($minutes+$extra))
            && ($session->isFlexible() ? $start < $session->ends_at : $deadline <= $session->ends_at)
            && $a->main_revision>=1 && $a->current_position>=1,409,'Timer ujian utama tidak konsisten.');
        $this->assertLedger($a,$minutes);
    }

    public function assertLedger(ExamAttempt $a,int $minutes): void
    {
        $total=0; $previous=$a->main_started_at?->addMinutes($minutes);
        $lastAt=null;
        foreach(DB::table('exam_time_extensions')->where('school_id',$a->school_id)->where('exam_attempt_id',$a->id)->orderBy('id')->get() as $e){
            abort_unless($previous && $a->main_started_at,409,'Riwayat waktu tidak konsisten.');
            $before=CarbonImmutable::parse($e->before_deadline,'UTC'); $after=CarbonImmutable::parse($e->after_deadline,'UTC');
            $at=CarbonImmutable::parse($e->occurred_at,'UTC'); $n=(int)$e->minutes; $total+=$n;
            abort_unless($n>=1 && $n<=15 && $total<=30 && $total===(int)$e->total_after
                && $before->equalTo($previous) && $after->equalTo($before->addMinutes($n))
                && $at >= $a->main_started_at && $at < $before && $at <= now('UTC')
                && (!$lastAt || $at >= $lastAt) && trim((string)$e->reason)!=='',409,'Riwayat waktu tidak konsisten.');
            $previous=$after; $lastAt=$at;
        }
        abort_unless($total===(int)($a->extra_minutes??0) && (!$previous || $previous->equalTo($a->main_deadline_at)),409,'Riwayat waktu tidak konsisten.');
    }
}
