<?php
namespace App\Services\Exams;

use App\Models\{ExamSession, ExamSessionParticipant, ExamSessionAdmission, ExamAttempt, ExamSecurityEvent, ExamAdmissionRecovery, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class ExamMonitoringService
{
    public const LABELS = [
        'not_started'=>'Belum mulai', 'prepared'=>'Persiapan', 'practice'=>'Latihan',
        'practice_completed'=>'Latihan selesai', 'in_progress'=>'Mengerjakan', 'blocked'=>'Diblokir',
        'due'=>'Menunggu finalisasi', 'completed'=>'Selesai', 'next_exam'=>'Menunggu ujian berikutnya',
        'closed'=>'Sesi berakhir, belum selesai',
        'inconsistent'=>'Perlu pemeriksaan',
    ];

    private function visible(User $actor): Builder
    {
        abort_unless(($actor->isAdmin() || $actor->isTeacher()) && $actor->canAccessSchool(),403);
        abort_unless(config('app.timezone')==='UTC' && date_default_timezone_get()==='UTC',503);
        $q=ExamSession::query()->where('school_id',$actor->school_id)->where('status','scheduled');
        if ($actor->isTeacher()) {
            $q->whereHas('supervisors',fn($u)=>$u->where('users.id',$actor->id)->where('users.school_id',$actor->school_id));
        }
        return $q;
    }

    public function listing(User $actor): array
    {
        $sessions=$this->visible($actor)->select(['id','school_id','name','code','timezone','starts_at','ends_at'])
            ->withCount('participants')->orderByRaw("CASE WHEN starts_at <= ? AND (ends_at > ? OR
                (timing_mode = 'flexible' AND EXISTS (SELECT 1 FROM exam_attempts
                    WHERE exam_attempts.exam_session_id = exam_sessions.id AND exam_attempts.school_id = exam_sessions.school_id
                    AND exam_attempts.status = 'in_progress' AND exam_attempts.main_deadline_at > ?))) THEN 0 ELSE 1 END",
                array_fill(0, 3, now('UTC')->format('Y-m-d H:i:s')))->orderByDesc('starts_at')->orderByDesc('id')->paginate(15);
        return ['sessions'=>$sessions]; // Blade only; do not serialize models for polling.
    }

    private function session(User $actor,int $id): ExamSession
    { return $this->visible($actor)->select('id','school_id','name','code','timezone','starts_at','ends_at','status','timing_mode')->findOrFail($id); }

    private function iso($date): ?string
    { return $date===null?null:Carbon::parse($date,'UTC')->utc()->toIso8601String(); }

    private function latest(array $values): ?string
    {
        $values=array_values(array_filter(array_map(fn($v)=>$this->iso($v),$values)));
        return $values===[]?null:max($values); // same UTC ISO format, seconds precision
    }

    // Use grouped SQL projections. Never load answer content, token/hash or scoring configuration.
    private function stats(string $table,ExamSession $s,bool $main,array $students)
    {
        $q=DB::table($table)->where('school_id',$s->school_id)
            ->whereIn('exam_attempt_id',ExamAttempt::query()->select('id')->where('school_id',$s->school_id)->where('exam_session_id',$s->id)->whereIn('student_id',$students))
            ->selectRaw('exam_attempt_id, COUNT(*) AS total, SUM(CASE WHEN answer IS NOT NULL THEN 1 ELSE 0 END) AS answered, MAX(saved_at) AS last_saved');
        if ($main) $q->selectRaw('SUM(CASE WHEN flagged = 1 THEN 1 ELSE 0 END) AS flagged');
        return $q->groupBy('exam_attempt_id')->get()->keyBy('exam_attempt_id');
    }

    private function roster(ExamSession $s)
    {
        return $s->participants()->where('school_id',$s->school_id)->with([
            'student'=>fn($q)=>$q->select('id','school_id','name','nisn','participant_number','is_active'),
            'schoolClass'=>fn($q)=>$q->select('id','school_id','grade','name'),
        ])->orderBy('student_id');
    }

    private function collect(ExamSession $s, $roster): array
    {
        $now=now('UTC');
        $plan=$s->exams()->where('school_id',$s->school_id)->with(['examVersion'=>fn($q)=>$q->select('id','school_id','title')->withCount(['practiceAssignments','questionAssignments'])])->get();
        $students=$roster->pluck('student_id')->all();
        $grants=ExamSessionAdmission::query()->where('school_id',$s->school_id)->where('exam_session_id',$s->id)->whereIn('student_id',$students)
            ->get(['id','student_id','admitted_at'])->keyBy('student_id');
        $attempts=ExamAttempt::query()->where('school_id',$s->school_id)->where('exam_session_id',$s->id)->whereIn('student_id',$students)
            ->get(['id','student_id','exam_version_id','planned_revision','status','prepared_at','practice_started_at','practice_deadline_at','practice_finished_at','main_started_at','main_deadline_at','submitted_at','blocked_at','violation_total','security_epoch','extra_minutes','updated_at'])->groupBy('student_id');
        // Match the heartbeat with the CURRENT grant binding. Never return hashes.
        $beats=DB::table('exam_attempt_heartbeats as h')->join('exam_attempts as a',function($j){
            $j->on('h.exam_attempt_id','=','a.id')->on('h.school_id','=','a.school_id');
        })->join('exam_session_admissions as g',function($j){
            $j->on('g.school_id','=','a.school_id')->on('g.exam_session_id','=','a.exam_session_id')->on('g.student_id','=','a.student_id');
        })->where('a.school_id',$s->school_id)->where('a.exam_session_id',$s->id)->whereIn('a.student_id',$students)->whereColumn('h.binding_hash','g.browser_hash')
            ->get(['h.exam_attempt_id','h.seen_at'])->keyBy('exam_attempt_id');
        $main=$this->stats('exam_attempt_questions',$s,true,$students);
        $practice=$this->stats('exam_practice_answers',$s,false,$students);
        $events=DB::table('exam_security_events')->where('school_id',$s->school_id)
            ->whereIn('exam_attempt_id',ExamAttempt::query()->select('id')->where('school_id',$s->school_id)->where('exam_session_id',$s->id)->whereIn('student_id',$students))
            ->selectRaw('exam_attempt_id, MAX(occurred_at) AS last_event')->groupBy('exam_attempt_id')->get()->keyBy('exam_attempt_id');
        $lastViolations=DB::table('exam_security_events as e')->where('e.school_id',$s->school_id)
            ->whereIn('e.id', DB::table('exam_security_events')->where('school_id',$s->school_id)->where('counted',true)
                ->whereIn('exam_attempt_id',$attempts->flatten(1)->pluck('id'))
                ->selectRaw('MAX(id)')->groupBy('exam_attempt_id'))
            ->get(['e.exam_attempt_id','e.kind','e.occurred_at'])->keyBy('exam_attempt_id');
        $recoveries=DB::table('exam_admission_recoveries')->where('school_id',$s->school_id)
            ->whereIn('exam_session_admission_id',ExamSessionAdmission::query()->select('id')->where('school_id',$s->school_id)->where('exam_session_id',$s->id)->whereIn('student_id',$students))
            ->selectRaw("exam_session_admission_id, MAX(updated_at) AS last_recovery,
                MAX(CASE WHEN status = 'pending' AND expires_at > ? THEN 1 ELSE 0 END) AS has_pending",
                [$now->format('Y-m-d H:i:s')])->groupBy('exam_session_admission_id')->get()->keyBy('exam_session_admission_id');
        $rows=[];
        foreach($roster as $p){
            $grant=$grants->get($p->student_id);
            $byVersion=($attempts->get($p->student_id)??collect())->keyBy('exam_version_id');
            $last=$this->latest([$grant?->admitted_at,$recoveries->get($grant?->id)?->last_recovery]);
            $current=null; $exams=[]; $finished=0; $violations=0; $invalid=$plan->isEmpty();
            foreach($plan as $planned){
                $a=$byVersion->pull($planned->exam_version_id); $v=$planned->examVersion;
                $m=$main->get($a?->id); $pr=$practice->get($a?->id);
                $status=$a?->status??'not_started'; $terminal=$a?->isSubmitted()??false;
                $deadline=match($status){ExamAttempt::PRACTICE=>$a->practice_deadline_at,ExamAttempt::IN_PROGRESS=>$a->main_deadline_at,default=>null};
                $isPractice=in_array($status,[ExamAttempt::PRACTICE,ExamAttempt::PRACTICE_COMPLETED],true);
                $due=$deadline!==null && $now >= $deadline;
                $invalid=$invalid || !$v || (int)$v->school_id!==(int)$s->school_id || ($a && (!$grant || $a->planned_revision!==$planned->planned_revision))
                    || ($a && $current!==null) || ($a && !in_array($status,[ExamAttempt::PREPARED,ExamAttempt::PRACTICE,ExamAttempt::PRACTICE_COMPLETED,ExamAttempt::IN_PROGRESS,ExamAttempt::SUBMITTED,ExamAttempt::AUTO_SUBMITTED],true))
                    || (in_array($status,[ExamAttempt::PRACTICE,ExamAttempt::IN_PROGRESS],true) && !$deadline)
                    || (in_array($status,[ExamAttempt::SUBMITTED,ExamAttempt::AUTO_SUBMITTED],true) && !$terminal)
                    || (($status===ExamAttempt::IN_PROGRESS||$terminal) && (!$m || (int)$m->total!==(int)$v?->question_assignments_count));
                $last=$this->latest([$last,$a?->updated_at,$a?->prepared_at,$a?->submitted_at,$m?->last_saved,$pr?->last_saved,$events->get($a?->id)?->last_event]);
                $violations+=(int)($a?->violation_total??0);
                $x=['position'=>$planned->position,'title'=>$v?->title??'Referensi tidak tersedia','attempt_id'=>$a?(int)$a->id:null,
                    'status'=>$status,'status_label'=>$terminal?($status===ExamAttempt::AUTO_SUBMITTED?'Dikumpulkan otomatis':'Dikumpulkan'):(self::LABELS[$status]??'Perlu pemeriksaan'),
                    'terminal'=>$terminal,'due'=>$due,'blocked'=>$status===ExamAttempt::IN_PROGRESS && $a->blocked_at!==null,
                    'answered'=>(int)($isPractice?($pr?->answered??0):($m?->answered??0)),
                    'total'=>(int)($isPractice?($v?->practice_assignments_count??0):($v?->question_assignments_count??0)),
                    'flagged'=>(int)($m?->flagged??0),'violations'=>(int)($a?->violation_total??0),
                    'security_epoch'=>(int)($a?->security_epoch??0),'extra_minutes'=>(int)($a?->extra_minutes??0),
                    'remaining_seconds'=>$deadline?max(0,$deadline->getTimestamp()-$now->getTimestamp()):null,
                    'submitted_at'=>$this->iso($a?->submitted_at)];
                $exams[]=$x;
                if ($terminal) $finished++;
                elseif ($current===null) $current=$x;
            }
            $invalid=$invalid||$byVersion->isNotEmpty();
            // A due active attempt takes priority over block; historic blocks are not live blocks.
            $state=$invalid?'inconsistent':($current===null?'completed':($current['due']?'due':($current['blocked']?'blocked':($now >= $s->ends_at && !in_array($current['status'],['practice','in_progress'],true)?'closed':$current['status']))));
            if($state==='not_started' && $finished>0) $state='next_exam';
            if(!isset(self::LABELS[$state])) $state='inconsistent';
            $lastViolation=$exams ? $lastViolations->only(array_filter(array_column($exams,'attempt_id')))->sortByDesc('occurred_at')->first() : null;
            $seen=$beats->get($current['attempt_id']??null)?->seen_at;
            $applicable=in_array($state,['practice','in_progress','blocked'],true);
            $connection=!$applicable?'not_applicable':(!$seen?'unobserved':($now->getTimestamp()-Carbon::parse($seen,'UTC')->getTimestamp()>75?'stale':'recent'));
            $connectionLabels=['not_applicable'=>'Tidak berlaku','unobserved'=>'Belum terpantau','stale'=>'Sinyal terlambat','recent'=>'Sinyal baru'];
            $rows[]=['connection'=>$connection,'connection_label'=>$connectionLabels[$connection],'last_seen_at'=>$this->iso($seen),
                'student_id' =>(int)$p->student_id,'name'=>$p->student?->name??'Peserta tidak tersedia','nisn'=>$p->student?->nisn,
                'participant_number'=>$p->student?->participant_number,
                'class'=>$p->schoolClass?->displayName()??'—','account_active'=>(bool)$p->student?->is_active,'admitted'=>$grant!==null,
                'state'=>$state,'state_label'=>self::LABELS[$state],'completed_exams'=>$finished,'total_exams'=>$plan->count(),
                'current'=>$current,'violations'=>$violations,
                'last_violation'=>match($lastViolation?->kind) {
                    'fullscreen_exit'=>'Keluar layar penuh', 'visibility_hidden'=>'Halaman tidak terlihat', default=>null,
                },
                'pending_recovery'=>(bool)$recoveries->get($grant?->id)?->has_pending,
                'can_unblock'=>$state==='blocked' && ($s->isFlexible() || $now<$s->ends_at),'last_activity_at'=>$last,
                'last_activity_label'=>$last?Carbon::parse($last)->setTimezone($s->timezone)->format('d/m/Y H:i:s'):'—','exams'=>$exams];
        }
        return ['rows'=>$rows,'server_now'=>$this->iso($now),'window'=>$now<$s->starts_at?'upcoming':($now >= $s->ends_at?'ended':'open')];
    }

    public function snapshot(User $actor,int $session,int $page=1, ?string $search=null, bool $violationsOnly=false): array
    {
        $s=$this->session($actor,$session);
        $roster=$this->roster($s);
        if ($search !== null && $search !== '') {
            $pattern='%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $roster->whereHas('student',fn($q)=>$q->where('school_id',$s->school_id)->where(
                fn($q)=>$q->whereRaw("name LIKE ? ESCAPE '!'",[$pattern])
                    ->orWhereRaw("nisn LIKE ? ESCAPE '!'",[$pattern])
                    ->orWhereRaw("participant_number LIKE ? ESCAPE '!'",[$pattern])
            ));
        }
        if ($violationsOnly) {
            $roster->whereIn('student_id',ExamAttempt::query()->select('student_id')->where('school_id',$s->school_id)
                ->where('exam_session_id',$s->id)->where('violation_total','>',0));
        }
        $total=$roster->count();
        $lastPage=max(1,(int)ceil($total/50));
        $page=max(1,min($page,$lastPage));
        // Preserve the legacy summary contract for existing consumers. Polling supplies a search parameter.
        $compact=$search !== null || $violationsOnly;
        $data=$this->collect($s,($compact?$roster->forPage($page,50):$roster)->get());
        $summary=array_fill_keys(array_keys(self::LABELS),0);
        foreach($data['rows'] as $r) $summary[$r['state']]++;
        $rows=$compact?$data['rows']:array_slice($data['rows'],($page-1)*50,50);
        foreach($rows as &$r) unset($r['exams']);
        unset($r);
        return ['session'=>['id'=>(int)$s->id,'name'=>$s->name,'code'=>$s->code,'timezone'=>$s->timezone,
            'starts_at'=>$this->iso($s->starts_at),'ends_at'=>$this->iso($s->ends_at)],'server_now'=>$data['server_now'],'window'=>$data['window'],
            'summary'=>$summary,'total'=>$total,'page'=>$page,'last_page'=>$lastPage,'rows'=>$rows];
    }

    public function participant(User $actor,int $session,int $student): array
    {
        $s=$this->session($actor,$session);
        abort_unless($s->participants()->where('school_id',$s->school_id)->where('student_id',$student)->exists(),404);
        $data=$this->collect($s,$this->roster($s)->where('student_id',$student)->get());
        $row=$data['rows'][0]??null;
        abort_unless($row,404);
        $ids=array_values(array_filter(array_column($row['exams'],'attempt_id')));
        $events=ExamSecurityEvent::query()->where('school_id',$s->school_id)->whereIn('exam_attempt_id',$ids)
            ->latest('id')->limit(30)->get(['exam_attempt_id','kind','counted','occurred_at','reason']);
        $grant=ExamSessionAdmission::query()->where('school_id',$s->school_id)->where('exam_session_id',$s->id)->where('student_id',$student)->first(['id','admitted_at']);
        $recovery=$grant?ExamAdmissionRecovery::query()->where('school_id',$s->school_id)->where('exam_session_admission_id',$grant->id)->latest('id')->limit(15)->get(['id','status','created_at','decided_at','expires_at','decision_reason']):collect();
        $extensions=DB::table('exam_time_extensions')->where('school_id',$s->school_id)->whereIn('exam_attempt_id',$ids)
            ->orderByDesc('id')->limit(30)->get(['exam_attempt_id','minutes','total_after','before_deadline','after_deadline','occurred_at','reason']);
        return ['extensions'=>$extensions->map(fn($e)=>['attempt_id'=>(int)$e->exam_attempt_id,'minutes'=>(int)$e->minutes,
                'total_after'=>(int)$e->total_after,'before'=>$this->iso($e->before_deadline),'after'=>$this->iso($e->after_deadline),'at'=>$this->iso($e->occurred_at),'reason'=>$e->reason])->all(),
            'session'=>['id'=>(int)$s->id,'name'=>$s->name,'timezone'=>$s->timezone], 'row'=>$row,
            'admitted_at'=>$this->iso($grant?->admitted_at),'events'=>$events->map(fn($e)=>['attempt_id'=>(int)$e->exam_attempt_id,'kind'=>$e->kind,'reason'=>$e->reason,'counted'=>$e->counted,'at'=>$this->iso($e->occurred_at)])->all(),
            'recoveries'=>$recovery->map(fn($r)=>['id'=>(int)$r->id,'reason'=>$r->decision_reason,'status'=>$r->effectiveStatus(),'at'=>$this->iso($r->created_at),'decided_at'=>$this->iso($r->decided_at)])->all()];
    }
}
