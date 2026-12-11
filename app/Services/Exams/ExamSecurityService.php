<?php
namespace App\Services\Exams;
use App\Models\{ExamAttempt,ExamSecurityEvent,ExamSession,School,User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB,Validator};
use Illuminate\Validation\ValidationException;
class ExamSecurityService
{
    public function __construct(private readonly ExamAdmissionService $admission,private readonly ExamAttemptService $attempts) {}
    public static function tolerance(ExamAttempt $a): int
    {
        $c=$a->examVersion->exam_config;
        $n=$c['violation_tolerance']??null;
        abort_unless(is_int($n)&&$n>=0&&$n<=20&&($c['fullscreen_required']??null)===true,409,'Aturan pengawasan tidak konsisten.');
        return $n;
    }
    public static function state(ExamAttempt $a): array
    {
        return ['blocked'=>$a->blocked_at!==null,'total'=>$a->violation_total,'cycle'=>$a->violation_cycle,
            'tolerance'=>self::tolerance($a),'epoch'=>$a->security_epoch,'revision'=>$a->main_revision];
    }
    private function input(array $input,array $rules): array
    {
        if(array_diff(array_keys($input),[...array_keys($rules),'_token'])!==[])
            throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
        return Validator::make($input,$rules)->validate();
    }
    private function event(ExamAttempt $a,User $actor,?string $id,string $kind,bool $counted,?string $reason=null): void
    {
        $e=new ExamSecurityEvent();
        $e->forceFill(['school_id'=>$a->school_id,'exam_attempt_id'=>$a->id,'actor_id'=>$actor->id,
            'event_id'=>$id,'security_epoch'=>$a->security_epoch,'kind'=>$kind,'counted'=>$counted,
            'blocked_after'=>$a->blocked_at!==null,'total_after'=>$a->violation_total,'cycle_after'=>$a->violation_cycle,
            'reason'=>$reason,'occurred_at'=>now('UTC')->startOfSecond()]);
        $e->save();
    }
    public function report(User $actor,int $session,string $browser,?string $agent,array $input): array
    {
        $d=$this->input($input,['attempt_id'=>['required','integer','min:1'],'epoch'=>['required','integer','min:0'],
            'event_id'=>['required','string','regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'kind'=>['required','in:fullscreen_exit,visibility_hidden']]);
        return $this->admission->withBoundGrant($actor,$session,$browser,$agent,function(User $actor,ExamSession $s)use($d){
            [, $a]=$this->attempts->resolve($actor,$s);
            abort_unless((int)$d['attempt_id']===(int)$a->id&&$a->status===ExamAttempt::IN_PROGRESS&&now('UTC')<$a->main_deadline_at,409,'Ujian tidak aktif.');
            $tolerance=self::tolerance($a);
            // Old pending reports cannot trigger a new block after staff unblock.
            abort_unless((int)$d['epoch']===$a->security_epoch,409,'Akses telah berubah. Muat ulang halaman.');
            $prior=ExamSecurityEvent::query()->where('school_id',$a->school_id)->where('exam_attempt_id',$a->id)->where('event_id',$d['event_id'])->first();
            if($prior){
                abort_unless($prior->kind===$d['kind']&&$prior->security_epoch===$a->security_epoch,409,'Referensi pelanggaran tidak sesuai.');
                return self::state($a)+['event_id'=>$d['event_id'],'counted'=>$prior->counted,'replayed'=>true];
            }
            // Once blocked, no further browser event is needed; preserve counters and audit.
            if($a->blocked_at!==null) return self::state($a)+['event_id'=>$d['event_id'],'counted'=>false,'replayed'=>false];
            $now=now('UTC')->startOfSecond();
            $counted=$a->last_violation_at===null||$now >= $a->last_violation_at->addSeconds(3);
            if($counted){
                $a->violation_total++; $a->violation_cycle++; $a->last_violation_at=$now;
                if($a->violation_cycle>$tolerance){ $a->blocked_at=$now; $a->main_revision++; }
                $a->save();
            }
            // Persist even suppressed IDs, so a late retry cannot become a counted violation.
            $this->event($a,$actor,$d['event_id'],$d['kind'],$counted);
            return self::state($a)+['event_id'=>$d['event_id'],'counted'=>$counted,'replayed'=>false];
        });
    }
    private function staff(User $actor): void
    {
        abort_unless(($actor->isAdmin()||$actor->isTeacher())&&$actor->canAccessSchool(),403);
        abort_unless(config('app.timezone')==='UTC'&&date_default_timezone_get()==='UTC',503);
    }
    private function visible(User $actor): Builder
    {
        $this->staff($actor);
        return ExamAttempt::query()->where('school_id',$actor->school_id)->whereHas('session',function($q)use($actor){
            $q->where('school_id',$actor->school_id);
            if($actor->isTeacher()) $q->whereHas('supervisors',fn($s)=>$s->where('users.id',$actor->id)->where('users.school_id',$actor->school_id));
        });
    }
    public function listing(User $actor): array
    {
        $rows=$this->visible($actor)->where(fn($q)=>$q->where('violation_total','>',0)->orWhereNotNull('blocked_at'))->with(['student','session','examVersion'])
            ->orderByRaw('CASE WHEN blocked_at IS NULL THEN 1 ELSE 0 END')->orderByDesc('id')->paginate(15);
        return ['records'=>$rows];
    }
    public function history(User $actor,int $attempt): array
    {
        $a=$this->visible($actor)->with(['student','session','examVersion'])->findOrFail($attempt);
        return ['attempt'=>$a,'events'=>ExamSecurityEvent::query()->where('school_id',$a->school_id)->where('exam_attempt_id',$a->id)->with('actor')->latest('id')->paginate(30)];
    }
    private function activeStaffAttempt(User $actor,int $attempt,\Closure $callback): ExamAttempt
    {
        $this->staff($actor);
        return DB::transaction(function()use($actor,$attempt,$callback){
            $school=School::query()->lockForUpdate()->findOrFail($actor->school_id);
            $fresh=$school->users()->findOrFail($actor->id); $fresh->setRelation('school',$school); $this->staff($fresh);
            $a=$this->visible($fresh)->lockForUpdate()->findOrFail($attempt); $s=$a->session;
            abort_unless($s->status==='scheduled' && $a->status===ExamAttempt::IN_PROGRESS && $a->main_deadline_at
                && now('UTC')<$a->main_deadline_at && ($s->isFlexible() || now('UTC')<$s->ends_at),409,'Ujian tidak aktif.');
            $row=$s->exams()->where('school_id',$a->school_id)->where('exam_version_id',$a->exam_version_id)->with('examVersion')->firstOrFail();
            abort_unless($row->planned_revision===$a->planned_revision && $row->examVersion->draft_revision===$a->planned_revision && $row->examVersion->status==='published' && $row->examVersion->published_at!==null,409,'Versi ujian tidak konsisten.');
            $student=$school->users()->findOrFail($a->student_id);
            abort_unless($student->isStudent() && $s->participants()->where('school_id',$a->school_id)->where('student_id',$a->student_id)->exists(),409,'Peserta tidak sesuai jadwal.');
            [, $current]=$this->attempts->resolve($student,$s);
            abort_unless((int)$current->id===(int)$a->id,409,'Urutan ujian tidak sesuai.');
            app(PracticeClock::class)->assertState($a,$s,$row->practice_minutes);
            app(MainExamClock::class)->assertState($a,$s,$row->main_minutes);
            return $callback($fresh,$a,$s,$row);
        },3);
    }
    public function manualBlock(User $actor,int $attempt,array $input): ExamAttempt
    {
        $d=$this->input($input,['epoch'=>['required','integer','min:0'],'reason'=>['required','string','max:500'],'confirm'=>['accepted']]);
        $reason=trim($d['reason']); if($reason==='') throw ValidationException::withMessages(['reason'=>'Alasan wajib diisi.']);
        return $this->activeStaffAttempt($actor,$attempt,function(User $fresh,ExamAttempt $a)use($d,$reason){
            abort_unless($a->blocked_at===null && $a->security_epoch===(int)$d['epoch'] && now('UTC')<$a->main_deadline_at,409,'Akses telah berubah.');
            $a->blocked_at=now('UTC')->startOfSecond(); $a->main_revision++; $a->save();
            $this->event($a,$fresh,null,'manual_block',false,$reason);
            return $a;
        });
    }
    public function extend(User $actor,int $attempt,array $input): ExamAttempt
    {
        $d=$this->input($input,['expected_extra'=>['required','integer','min:0','max:30'],'minutes'=>['required','integer','min:1','max:15'],'reason'=>['required','string','max:500'],'confirm'=>['accepted']]);
        $reason=trim($d['reason']); if($reason==='') throw ValidationException::withMessages(['reason'=>'Alasan wajib diisi.']);
        return $this->activeStaffAttempt($actor,$attempt,function(User $fresh,ExamAttempt $a,ExamSession $s,$row)use($d,$reason){
            abort_unless((int)$a->extra_minutes===(int)$d['expected_extra'],409,'Tambahan waktu telah berubah. Muat ulang halaman.');
            $n=(int)$d['minutes']; $total=(int)$a->extra_minutes+$n; $before=$a->main_deadline_at; $after=$before->addMinutes($n);
            $later=$s->exams()->where('position','>',$row->position)->get()->sum(fn($r)=>$r->main_minutes+$r->practice_minutes);
            if($total>30 || (!$s->isFlexible() && $after->addMinutes($later)>$s->ends_at))
                throw ValidationException::withMessages(['minutes'=>'Tambahan waktu melampaui batas atau alokasi sesi.']);
            $now=now('UTC')->startOfSecond(); abort_unless($now<$before,409,'Waktu ujian telah berakhir.');
            DB::table('exam_time_extensions')->insert(['school_id'=>$a->school_id,'exam_attempt_id'=>$a->id,'actor_id'=>$fresh->id,
                'minutes'=>$n,'total_after'=>$total,'before_deadline'=>$before,'after_deadline'=>$after,'occurred_at'=>$now,'reason'=>$reason]);
            // No answer revision change; an already in-flight answer remains valid if otherwise authorized.
            $a->extra_minutes=$total; $a->main_deadline_at=$after; $a->save();
            app(MainExamClock::class)->assertState($a,$s,$row->main_minutes);
            return $a;
        });
    }
    public function unblock(User $actor,int $attempt,array $input): ExamAttempt
    {
        $this->staff($actor);
        $d=$this->input($input,['epoch'=>['required','integer','min:0'],'reason'=>['required','string','max:500'],'confirm'=>['accepted']]);
        $reason=trim($d['reason']);
        if($reason==='') throw ValidationException::withMessages(['reason'=>'Alasan wajib diisi.']);
        return DB::transaction(function()use($actor,$attempt,$d,$reason){
            $school=School::query()->lockForUpdate()->findOrFail($actor->school_id);
            $fresh=$school->users()->findOrFail($actor->id); $fresh->setRelation('school',$school); $this->staff($fresh);
            $a=$this->visible($fresh)->lockForUpdate()->findOrFail($attempt);
            $s=$a->session;
            abort_unless($a->status===ExamAttempt::IN_PROGRESS&&$a->blocked_at!==null&&(int)$d['epoch']===$a->security_epoch
                &&$s->status==='scheduled'&&($s->isFlexible() || now('UTC')<$s->ends_at)
                &&now('UTC')<$a->main_deadline_at,409,'Blokir tidak lagi dapat dibuka.');
            $a->blocked_at=null; $a->violation_cycle=0; $a->last_violation_at=null; $a->security_epoch++; $a->main_revision++; $a->save();
            $this->event($a,$fresh,null,'unblock',false,$reason);
            return $a;
        },3);
    }
}
