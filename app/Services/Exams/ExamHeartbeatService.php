<?php
namespace App\Services\Exams;
use App\Models\{ExamAttempt,ExamSession,User};
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\ValidationException;
class ExamHeartbeatService
{
    public function __construct(private readonly ExamAdmissionService $admission,private readonly ExamAttemptService $attempts) {}
    public function beat(User $actor,int $session,string $browser,?string $agent,array $input): array
    {
        if(array_diff(array_keys($input),['attempt_id','_token'])!==[]) throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
        $d=Validator::make($input,['attempt_id'=>['required','integer','min:1']])->validate();
        return $this->admission->withBoundGrant($actor,$session,$browser,$agent,function(User $actor,ExamSession $s,$grant,$hash)use($d){
            [, $a]=$this->attempts->resolve($actor,$s);
            abort_unless((int)$a->id===(int)$d['attempt_id'] && in_array($a->status,[ExamAttempt::PRACTICE,ExamAttempt::IN_PROGRESS],true),409,'Pengerjaan tidak aktif.');
            $main=$a->status===ExamAttempt::IN_PROGRESS;
            $deadline=$main?$a->main_deadline_at:$a->practice_deadline_at;
            $now=now('UTC')->startOfSecond();
            abort_unless($deadline && $now<$deadline,409,'Waktu pengerjaan telah berakhir.');
            // The school lock is already held by withBoundGrant. No attempt or answer write.
            DB::table('exam_attempt_heartbeats')->updateOrInsert(['exam_attempt_id'=>$a->id],
                ['school_id'=>$a->school_id,'binding_hash'=>$hash,'seen_at'=>$now]);
            return ['attempt_id'=>(int)$a->id,'status'=>$a->status,'seen_at'=>$now->toIso8601String(),
                'deadline_at'=>$deadline->toIso8601String(),'remaining_seconds'=>max(0,$deadline->getTimestamp()-$now->getTimestamp()),
                'blocked'=>$main && $a->blocked_at!==null,'epoch'=>$main?$a->security_epoch:0,
                'submit_threshold'=>$main?ExamSubmissionService::manualThreshold($a):-1];
        });
    }
}