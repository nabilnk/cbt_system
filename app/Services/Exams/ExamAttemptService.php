<?php

namespace App\Services\Exams;

use App\Models\{ExamAttempt,ExamSession,ExamSessionAdmission,User};
use Illuminate\Validation\ValidationException;

class ExamAttemptService
{
    public function __construct(private readonly ExamAdmissionService $admission,
        private readonly PracticeClock $clock,private readonly MainExamClock $mainClock) {}

    // Internal resolver. Caller must have an authorized session and hold the school lock.
    public function resolve(User $actor,ExamSession $session,bool $create=false,bool $allowAbsent=false): array
    {
        $rows=$session->exams()->with('examVersion')->get();
        $attempts=ExamAttempt::query()->where('school_id',$actor->school_id)
            ->where('exam_session_id',$session->id)->where('student_id',$actor->id)
            ->lockForUpdate()->get()->keyBy('exam_version_id');
        $current=null;
        $existing=null;
        $remaining=0;
        foreach ($rows as $row) {
            $attempt=$attempts->pull($row->exam_version_id);
            if ($attempt) {
                abort_unless($attempt->planned_revision === $row->planned_revision,409,'Versi attempt tidak sesuai jadwal.');
            }
            if ($current === null && $attempt?->isSubmitted()) continue;
            if ($current === null) {
                $current=$row;
                $existing=$attempt;
                if ($existing) {
                    $this->clock->assertState($existing,$session,$row->practice_minutes);
                    $this->mainClock->assertState($existing,$session,$row->main_minutes);
                }
            } else {
                abort_if($attempt !== null,409,'Urutan attempt tidak sesuai jadwal.');
            }
            $remaining += $row->main_minutes + $row->practice_minutes;
        }
        abort_if($attempts->isNotEmpty(),409,'Referensi attempt tidak sesuai jadwal.');
        abort_unless($current,409,'Seluruh ujian pada sesi telah diselesaikan.');
        if (!$session->isFlexible() && (!$existing || $existing->status===ExamAttempt::PREPARED) && now('UTC')->addMinutes($remaining) > $session->ends_at) {
            throw ValidationException::withMessages(['session'=>'Waktu tersisa tidak cukup untuk ujian dan latihan yang belum diselesaikan.']);
        }
        if (!$existing && $create) {
            $existing=new ExamAttempt();
            $existing->school_id=$actor->school_id;
            $existing->exam_session_id=$session->id;
            $existing->student_id=$actor->id;
            $existing->exam_version_id=$current->exam_version_id;
            $existing->planned_revision=$current->planned_revision;
            $existing->status=ExamAttempt::PREPARED;
            $existing->prepared_at=now('UTC');
            $existing->save();
        }
        abort_unless($existing || $allowAbsent,404,'Persiapan ujian belum dibuat.');
        return [$current,$existing,$rows,$remaining];
    }

    private function current(User $actor,ExamSession $session,bool $create): array
    {
        [$current,$existing,$rows]=$this->resolve($actor,$session,$create);
        // Explicit projection. Never return full ExamVersion or QuestionVersion.
        return ['id'=>(int)$existing->id,'session_id'=>(int)$session->id,'session_name'=>$session->name,
            'position'=>$current->position,'total_exams'=>$rows->count(),'title'=>$current->examVersion->title,
            'version'=>$current->examVersion->version_number,'status'=>$existing->status,
            'main_minutes'=>$current->main_minutes,'practice_minutes'=>$current->practice_minutes,
            'instructions'=>(string)($current->examVersion->practice_config['instructions']??'')];
    }

    public function prepare(User $actor,int $id,string $browser,?string $agent): array
    {
        return $this->admission->withBoundGrant($actor,$id,$browser,$agent,
            fn(User $actor,ExamSession $session)=>$this->current($actor,$session,true));
    }
    public function show(User $actor,int $id,string $browser,?string $agent): array
    {
        return $this->admission->withBoundGrant($actor,$id,$browser,$agent,
            fn(User $actor,ExamSession $session)=>$this->current($actor,$session,false));
    }
}
