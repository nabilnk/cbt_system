<?php
namespace App\Services\Exams;
use App\Models\{ExamAttempt,ExamAttemptQuestion,QuestionVersion};
use App\Enums\QuestionVersionStatus;
use Illuminate\Support\Collection;

class MainExamQuestionService
{
    public function __construct(private readonly PracticeQuestionService $content) {}

    // The pinned assignment is authoritative, never a request-supplied question list.
    public function assignments(ExamAttempt $a): Collection
    {
        $exam=$a->examVersion()->with('examPackage')->firstOrFail();
        $subject=(int)$exam->examPackage->subject_id;
        $rows=$exam->questionAssignments()->with('questionVersion.question','questionVersion.options','questionVersion.stimulus')->get();
        abort_unless($rows->count()>=1 && $rows->count()<=200,409,'Daftar soal ujian tidak tersedia.');
        $practice=$exam->practiceAssignments()->with('questionVersion')->get()->map(fn($r)=>(int)$r->questionVersion->question_id)->all();
        $seen=[];
        foreach ($rows as $i=>$row) {
            $v=$row->questionVersion; $q=$v?->question;
            abort_unless($q && (int)$row->school_id===(int)$a->school_id && (int)$v->school_id===(int)$a->school_id
                && (int)$q->school_id===(int)$a->school_id && (int)$v->subject_id===$subject && (int)$q->subject_id===$subject
                && $v->status===QuestionVersionStatus::Published && $v->published_at!==null && $row->position===$i+1
                && $row->weight_points>=1 && $row->weight_points<=1000
                && !in_array((int)$q->id,$seen,true) && !in_array((int)$q->id,$practice,true),409,'Referensi soal ujian tidak konsisten.');
            $seen[]=(int)$q->id;
        }
        return $rows;
    }
    private function permute(array $values): array
    {
        // Fisher-Yates; random order may legitimately equal original order.
        for ($i=count($values)-1;$i>0;$i--) {
            $j=random_int(0,$i); [$values[$i],$values[$j]]=[$values[$j],$values[$i]];
        }
        return $values;
    }
    private function keys(QuestionVersion $v): array
    {
        return ['items'=>$v->options->whereIn('group_key',['item','choice'])->pluck('option_key')->values()->all(),
            'targets'=>$v->options->where('group_key','target')->pluck('option_key')->values()->all()];
    }
    public function config(ExamAttempt $a): array
    {
        $c=$a->examVersion->exam_config;
        abort_unless(is_array($c) && ($c['schema_version']??null)===1
            && is_bool($c['shuffle_questions']??null) && is_bool($c['shuffle_answers']??null)
            && in_array($c['navigation_mode']??null,['free','sequential'],true),409,'Konfigurasi ujian tidak konsisten.');
        return $c;
    }
    // Caller holds school and attempt locks; called exactly once during start transaction.
    public function create(ExamAttempt $a): void
    {
        $query=$this->query($a);
        abort_if($query->exists(),409,'Snapshot soal sudah tersedia sebelum ujian dimulai.');
        $rows=$this->assignments($a); $c=$this->config($a);
        $this->content->validateAll($rows->pluck('questionVersion')->all(),true);
        $ordered=$rows->all();
        if ($c['shuffle_questions']) $ordered=$this->permute($ordered);
        foreach ($ordered as $i=>$row) {
            $order=$this->keys($row->questionVersion);
            if ($c['shuffle_answers']) foreach ($order as $k=>$list) $order[$k]=$this->permute($list);
            $q=new ExamAttemptQuestion();
            $q->school_id=$a->school_id; $q->exam_attempt_id=$a->id;
            $q->question_version_id=$row->question_version_id; $q->position=$i+1;
            $q->weight_points=$row->weight_points; $q->option_order=$order;
            $q->save();
        }
    }
    private function query(ExamAttempt $a)
    {
        return ExamAttemptQuestion::query()->where('school_id',$a->school_id)->where('exam_attempt_id',$a->id);
    }
    private function sameKeys(mixed $got,array $expected): bool
    {
        if (!is_array($got) || !array_is_list($got) || count($got)!==count($expected)) return false;
        foreach ($got as $key) if (!is_string($key)) return false;
        sort($got,SORT_STRING); sort($expected,SORT_STRING);
        return $got===$expected;
    }
    public function snapshot(ExamAttempt $a): Collection
    {
        $assigned=$this->assignments($a)->keyBy('question_version_id'); $c=$this->config($a);
        $rows=$this->query($a)->orderBy('position')->get();
        abort_unless($rows->count()===$assigned->count() && $a->current_position>=1 && $a->current_position<=$rows->count(),409,'Snapshot soal tidak lengkap.');
        foreach ($rows as $i=>$q) {
            $row=$assigned->pull($q->question_version_id);
            abort_unless($row && $q->position===$i+1 && $q->weight_points===$row->weight_points
                && ($c['shuffle_questions'] || $row->position===$q->position),409,'Snapshot soal tidak konsisten.');
            $v=$row->questionVersion; $keys=$this->keys($v); $order=$q->option_order;
            abort_unless(is_array($order) && count($order)===2
                && $this->sameKeys($order['items']??null,$keys['items']) && $this->sameKeys($order['targets']??null,$keys['targets'])
                && ($c['shuffle_answers'] || ($order['items']===$keys['items'] && $order['targets']===$keys['targets'])),409,'Urutan opsi tidak konsisten.');
            $q->setRelation('questionVersion',$v);
        }
        abort_unless($assigned->isEmpty(),409,'Snapshot soal tidak lengkap.');
        return $rows;
    }
    public function project(ExamAttemptQuestion $q,int $session): array
    {
        $out=$this->content->project($q->questionVersion,$session,$q->answer,'student.exam-sessions.main.media');
        foreach (['items','targets'] as $group) {
            $byKey=array_column($out[$group],null,'key');
            $out[$group]=array_map(fn($key)=>$byKey[$key],$q->option_order[$group]);
        }
        return $out;
    }
    public function normalize(ExamAttemptQuestion $q,mixed $answer): array|string|null
    { return $this->content->normalize($q->questionVersion,$answer); }
    public function media(ExamAttemptQuestion $q,int $media): \Symfony\Component\HttpFoundation\StreamedResponse
    { return $this->content->media($q->questionVersion,$media); }
}