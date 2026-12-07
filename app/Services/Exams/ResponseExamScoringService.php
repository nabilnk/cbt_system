<?php
declare(strict_types=1);
namespace App\Services\Exams;
use App\Services\Scoring\ResponseWeightedV1;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class ResponseExamScoringService {
    public function __construct(private ResponseWeightedV1 $engine) {}
    private function check(bool $ok): void {
        if (!$ok) throw ValidationException::withMessages(['publication'=>'Hasil belum siap. Hitung ulang nilai terlebih dahulu.']);
    }
    public function resolve(array $r, bool $create = false): array {
        $this->check(DB::transactionLevel() > 0 && $r['status'] === ScoringCohortService::READY);
        $m=$r['manifest']; $k=$m['key']; $school=(int)$k['school_id'];
        $input=json_encode($m,JSON_THROW_ON_ERROR); $hash=hash('sha256',$input);
        $this->check(hash_equals($hash,$r['fingerprint']));
        $result=$this->engine->calculate($m);
        $output=json_encode($result,JSON_THROW_ON_ERROR);
        $key=hash('sha256',ResponseWeightedV1::METHOD.':alpha=1:'.$hash);
        $query=DB::table('exam_response_score_runs')->where('school_id',$school)->where('run_key',$key);
        $run=$query->first(); $created=false;
        if (!$run && $create) {
            $id=DB::table('exam_response_score_runs')->insertGetId([
                'school_id'=>$school,'exam_period_id'=>$k['exam_period_id'],'exam_package_id'=>$k['exam_package_id'],
                'exam_version_id'=>$k['exam_version_id'],'planned_revision'=>$k['planned_revision'],
                'algorithm'=>ResponseWeightedV1::METHOD,'input_hash'=>$hash,'run_key'=>$key,
                'input_snapshot'=>$input,'output_snapshot'=>$output,'created_at'=>now('UTC'),
            ]);
            $run=$query->first(); $created=true;
        }
        $this->check($run !== null && $run->algorithm === ResponseWeightedV1::METHOD
            && (int)$run->exam_period_id === (int)$k['exam_period_id']
            && (int)$run->exam_package_id === (int)$k['exam_package_id']
            && (int)$run->exam_version_id === (int)$k['exam_version_id']
            && (int)$run->planned_revision === (int)$k['planned_revision']
            && hash_equals($hash,$run->input_hash) && $run->input_snapshot === $input && $run->output_snapshot === $output);
        $rows=[];
        foreach($m['members'] as $member) {
            if ($member['state'] !== 'eligible') continue;
            $attempt=$member['attempt_id'];
            $this->check(isset($result['scores'][$attempt]));
            $rows[]=['exam_attempt_id'=>$attempt,'student_id'=>$member['student_id'],
                'regular_score_id'=>null,'response_run_id'=>(int)$run->id,'score_revision'=>1,'score'=>$result['scores'][$attempt]];
        }
        $this->check(count($rows)>0 && count($rows)===count($result['scores']));
        usort($rows,fn($a,$b)=>$a['exam_attempt_id']<=>$b['exam_attempt_id']);
        return ['created'=>$created,'rows'=>$rows,'key'=>$k,'cohort'=>$hash,
            'fingerprint'=>hash('sha256',json_encode([$hash,$rows],JSON_THROW_ON_ERROR))];
    }
}