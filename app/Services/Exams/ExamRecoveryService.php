<?php

namespace App\Services\Exams;

use App\Models\{ExamAdmissionRecovery,ExamAttempt,ExamSession,ExamSessionAdmission,School,User};
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\ValidationException;

class ExamRecoveryService
{
    public function __construct(private readonly ExamAdmissionService $admission) {}

    private function reason(array $input,bool $staff=false): string
    {
        $allowed=$staff?['reason','confirm','_token']:['reason','_token'];
        if (array_diff(array_keys($input),$allowed)!==[]) {
            throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
        }
        $rules=['reason'=>['required','string','max:500']];
        if ($staff) $rules['confirm']=['accepted'];
        $data=Validator::make($input,$rules)->validate();
        $reason=trim($data['reason']);
        if ($reason==='') throw ValidationException::withMessages(['reason'=>'Alasan wajib diisi.']);
        return $reason;
    }

    private function assertRecoverable(User $student,ExamSession $session,int $minutes): void
    {
        // Batch 5.2 handles pre-attempt recovery only. Later engine must extend policy
        // for started attempts without resetting timers or answers.
        abort_if(ExamAttempt::query()->where('school_id',$student->school_id)
            ->where('exam_session_id',$session->id)->where('student_id',$student->id)
            ->where(fn($q)=>$q->where('status','!=',ExamAttempt::PREPARED)->orWhereNotNull('submitted_at'))->exists(),409,
            'Pemulihan untuk ujian yang telah dimulai memerlukan penanganan petugas.');
        if (now('UTC')->addMinutes($minutes)>$session->ends_at) {
            throw ValidationException::withMessages(['session'=>'Waktu tersisa tidak cukup untuk latihan dan ujian.']);
        }
    }

    private function queue(ExamSessionAdmission $grant): Builder
    {
        return ExamAdmissionRecovery::query()->where('school_id',$grant->school_id)
            ->where('exam_session_admission_id',$grant->id);
    }

    public function request(User $student,int $id,string $browser,?string $agent,array $input): ExamAdmissionRecovery
    {
        $reason=$this->reason($input);
        return $this->admission->withRecoveryCandidate($student,$id,$browser,$agent,
            function(User $student,ExamSession $session,ExamSessionAdmission $grant,string $hash,int $minutes) use ($reason) {
                $this->assertRecoverable($student,$session,$minutes);
                $existing=$this->queue($grant)->where('status','pending')->where('expires_at','>',now('UTC'))
                    ->where('from_browser_hash',$grant->browser_hash)->where('to_browser_hash',$hash)->first();
                if ($existing) return $existing;
                // Cap live requests per grant; per-account HTTP throttle also applies.
                if ($this->queue($grant)->where('status','pending')->where('expires_at','>',now('UTC'))->count()>=5) {
                    throw ValidationException::withMessages(['reason'=>'Terlalu banyak permintaan aktif. Hubungi pengawas.']);
                }
                $r=new ExamAdmissionRecovery();
                $r->school_id=$grant->school_id;
                $r->exam_session_admission_id=$grant->id;
                $r->reference=strtoupper(bin2hex(random_bytes(8)));
                $r->from_browser_hash=$grant->browser_hash;
                $r->to_browser_hash=$hash;
                $r->reason=$reason;
                $r->status='pending';
                $expiry=now('UTC')->addMinutes(10);
                $r->expires_at=$expiry < $session->ends_at ? $expiry : $session->ends_at;
                $r->save();
                return $r;
            });
    }

    public function studentHistory(User $student,int $id,string $browser,?string $agent): array
    {
        return $this->admission->withRecoveryCandidate($student,$id,$browser,$agent,
            function(User $student,ExamSession $session,ExamSessionAdmission $grant,string $hash) {
                return $this->queue($grant)->where('to_browser_hash',$hash)->latest('id')->limit(10)->get()
                    ->map(fn($r)=>['reference'=>$r->reference,'status'=>$r->effectiveStatus(),
                        'expires_at'=>$r->expires_at->setTimezone($session->timezone)->format('d/m/Y H:i:s'),
                        'decision_reason'=>$r->decision_reason])->all();
            });
    }

    private function staff(User $actor): void
    {
        abort_unless(($actor->isAdmin() || $actor->isTeacher()) && $actor->canAccessSchool(),403);
        abort_unless(config('app.timezone')==='UTC' && date_default_timezone_get()==='UTC',503);
    }

    private function visible(User $actor): Builder
    {
        $this->staff($actor);
        return ExamAdmissionRecovery::query()->where('school_id',$actor->school_id)
            ->whereHas('admission.session',function($q) use ($actor) {
                $q->where('school_id',$actor->school_id);
                if ($actor->isTeacher()) $q->whereHas('supervisors',fn($s)=>$s->where('users.id',$actor->id)
                    ->where('users.school_id',$actor->school_id));
            });
    }
    private function mutate(User $actor,Closure $callback): mixed
    {
        $this->staff($actor);
        return DB::transaction(function() use ($actor,$callback) {
            $school=School::query()->lockForUpdate()->findOrFail($actor->school_id);
            $fresh=$school->users()->findOrFail($actor->id);
            $fresh->setRelation('school',$school);
            $this->staff($fresh);
            return $callback($fresh);
        },3);
    }
    public function listing(User $actor): LengthAwarePaginator
    {
        return $this->visible($actor)->with(['admission.student','admission.session','decider'])
            ->orderByRaw("CASE WHEN status = 'pending' AND expires_at > ? THEN 0 ELSE 1 END",[now('UTC')->format('Y-m-d H:i:s')])
            ->orderByDesc('id')->paginate(15);
    }

    public function decide(User $actor,int $id,array $input,bool $approve): ExamAdmissionRecovery
    {
        $reason=$this->reason($input,true);
        return $this->mutate($actor,function(User $actor) use ($id,$reason,$approve) {
            $r=$this->visible($actor)->lockForUpdate()->findOrFail($id);
            abort_unless($r->effectiveStatus()==='pending',409,'Permintaan tidak lagi aktif.');
            $grant=ExamSessionAdmission::query()->where('school_id',$actor->school_id)
                ->lockForUpdate()->findOrFail($r->exam_session_admission_id);
            abort_unless(hash_equals($grant->browser_hash,$r->from_browser_hash)
                && !hash_equals($grant->browser_hash,$r->to_browser_hash),409,'Akses browser telah berubah.');
            $session=ExamSession::query()->where('school_id',$actor->school_id)->lockForUpdate()->findOrFail($grant->exam_session_id);
            abort_unless($session->status==='scheduled' && now('UTC') >= $session->starts_at && now('UTC') < $session->ends_at,409,
                'Sesi tidak sedang berlangsung.');
            if ($approve) {
                $student=$actor->school->users()->findOrFail($grant->student_id);
                $student->setRelation('school',$actor->school);
                $minutes=$this->admission->assertPreAttemptEligibility($student,$session);
                $this->assertRecoverable($student,$session,$minutes);
                $grant->browser_hash=$r->to_browser_hash;
                $grant->save();
                // Other tickets become unusable, including on a third browser.
                $this->queue($grant)->where('id','!=',$r->id)->where('status','pending')->update([
                    'status'=>'superseded','decided_by'=>$actor->id,'decision_reason'=>'Akses telah dipindahkan melalui permintaan lain.',
                    'decided_at'=>now('UTC'),'updated_at'=>now('UTC')]);
            }
            $r->status=$approve?'approved':'rejected';
            $r->decided_by=$actor->id;
            $r->decision_reason=$reason;
            $r->decided_at=now('UTC');
            $r->save();
            return $r;
        });
    }
}