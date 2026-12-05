<?php
namespace App\Services\Exams;
use App\Models\{ExamAttempt,ExamSession,User};
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MainExamEngineService
{
    public function __construct(private readonly ExamAdmissionService $admission,
        private readonly ExamAttemptService $attempts,private readonly MainExamQuestionService $questions) {}

    private function context(User $actor,int $session,string $browser,?string $agent,Closure $callback): mixed
    {
        return $this->admission->withBoundGrant($actor,$session,$browser,$agent,
            function(User $actor,ExamSession $s) use ($callback) {
                [$row,$a,$rows,$remaining]=$this->attempts->resolve($actor,$s);
                return $callback($s,$row,$a,$remaining);
            });
    }
    private function input(array $input,array $rules): array
    {
        if (array_diff(array_keys($input),[...array_keys($rules),'_token'])!==[]) {
            throw ValidationException::withMessages(['request'=>'Data permintaan tidak valid.']);
        }
        return Validator::make($input,$rules)->validate();
    }
    private function assertId(ExamAttempt $a,array $data): void
    { abort_unless((int)$data['attempt_id']===(int)$a->id,409,'Attempt sudah berubah. Muat ulang halaman.'); }
    private function active(ExamAttempt $a): void
    { abort_unless($a->status===ExamAttempt::IN_PROGRESS && now('UTC') < $a->main_deadline_at,409,'Ujian belum dimulai atau waktu telah berakhir.'); }
    private function position(ExamAttempt $a,$rows,?int $position,string $mode): int
    {
        $pos=$position??$a->current_position;
        abort_unless($pos>=1 && $pos<=$rows->count(),404);
        abort_if($mode==='sequential' && $pos!==$a->current_position,409,'Navigasi ujian ini harus berurutan tanpa kembali.');
        return $pos;
    }
    public function start(User $actor,int $session,string $browser,?string $agent,array $input): array
    {
        $data=$this->input($input,['attempt_id'=>['required','integer','min:1'],'confirm'=>['accepted']]);
        return $this->context($actor,$session,$browser,$agent,function($s,$row,$a,$remaining) use($data) {
            $this->assertId($a,$data);
            if ($a->status===ExamAttempt::IN_PROGRESS) {
                $this->questions->snapshot($a);
                return ['attempt_id'=>(int)$a->id,'position'=>$a->current_position];
            }
            abort_unless($a->status===ExamAttempt::PRACTICE_COMPLETED,409,'Selesaikan latihan terlebih dahulu.');
            // No timer starts until validation and snapshot creation succeed.
            $this->questions->create($a);
            $now=now('UTC')->startOfSecond();
            // Current practice has finished; reserve current main and all future main/practice durations.
            if ($now->copy()->addMinutes($remaining-$row->practice_minutes)>$s->ends_at) {
                throw ValidationException::withMessages(['session'=>'Waktu tersisa tidak cukup untuk seluruh ujian.']);
            }
            $a->main_started_at=$now;
            $a->main_deadline_at=$now->copy()->addMinutes($row->main_minutes);
            $a->status=ExamAttempt::IN_PROGRESS;
            $a->main_revision=1; $a->current_position=1; $a->save();
            return ['attempt_id'=>(int)$a->id,'position'=>1];
        });
    }
    public function show(User $actor,int $session,string $browser,?string $agent,?int $position=null): array
    {
        return $this->context($actor,$session,$browser,$agent,function($s,$row,$a) use($position) {
            abort_unless($a->status===ExamAttempt::IN_PROGRESS,409,'Ujian utama belum dimulai.');
            $rows=$this->questions->snapshot($a); $c=$this->questions->config($a);
            $pos=$this->position($a,$rows,$position,$c['navigation_mode']);
            $now=now('UTC'); $open=$now < $a->main_deadline_at;
            $navigation=$rows->map(fn($q)=>['position'=>$q->position,'answered'=>$q->answer!==null])->all();
            return ['attempt_id'=>(int)$a->id,'session_id'=>(int)$s->id,'title'=>$row->examVersion->title,
                'revision'=>$a->main_revision,'position'=>$pos,'total'=>$rows->count(),
                'answered'=>count(array_filter($navigation,fn($q)=>$q['answered'])),'navigation'=>$navigation,
                'navigation_mode'=>$c['navigation_mode'],'expired'=>!$open,
                'duration_minutes'=>$row->main_minutes,
                'remaining_seconds'=>$open?max(0,$a->main_deadline_at->getTimestamp()-$now->getTimestamp()):0,
                'deadline_at'=>$a->main_deadline_at->toIso8601String(),'server_now'=>$now->toIso8601String(),
                'question'=>$open?$this->questions->project($rows[$pos-1],$s->id):null];
        });
    }
    public function save(User $actor,int $session,int $position,string $browser,?string $agent,array $input): array
    {
        $data=$this->input($input,['attempt_id'=>['required','integer','min:1'],'revision'=>['required','integer','min:1'],
            'answer'=>['nullable'],'action'=>['required','in:save,next']]);
        return $this->context($actor,$session,$browser,$agent,function($s,$row,$a) use($position,$data) {
            $this->assertId($a,$data); $this->active($a);
            abort_unless((int)$data['revision']===$a->main_revision,409,'Jawaban telah berubah. Muat ulang halaman.');
            $rows=$this->questions->snapshot($a); $c=$this->questions->config($a);
            $pos=$this->position($a,$rows,$position,$c['navigation_mode']);
            if ($data['action']==='next' && $pos===$rows->count()) {
                throw ValidationException::withMessages(['action'=>'Ini soal terakhir.']);
            }
            $q=$rows[$pos-1]; $answer=$this->questions->normalize($q,$data['answer']??null);
            $this->active($a); // Deadline rechecked immediately before persistence.
            $q->answer=$answer; $q->saved_at=now('UTC'); $q->save();
            $a->current_position=$data['action']==='next'?$pos+1:$pos;
            $a->main_revision++; $a->save();
            return ['revision'=>$a->main_revision,'position'=>$a->current_position];
        });
    }
    public function media(User $actor,int $session,int $question,int $media,string $browser,?string $agent): StreamedResponse
    {
        return $this->context($actor,$session,$browser,$agent,function($s,$row,$a) use($question,$media) {
            $this->active($a); $rows=$this->questions->snapshot($a);
            $q=$rows->first(fn($r)=>(int)$r->question_version_id===$question);
            abort_unless($q,404);
            $this->position($a,$rows,$q->position,$this->questions->config($a)['navigation_mode']);
            return $this->questions->media($q,$media);
        });
    }
}