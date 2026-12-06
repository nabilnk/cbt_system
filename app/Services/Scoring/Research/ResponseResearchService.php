<?php

declare(strict_types=1);
namespace App\Services\Scoring\Research;

use App\Services\Exams\ScoringCohortService;
use Illuminate\Support\Facades\DB;
use LogicException;

final class ResponseResearchService
{
    public function __construct(private ScoringCohortService $cohorts, private ErbsV1 $engine) {}

    public function run(int $school, int $period, int $package, int $version): array
    {
        if (!app()->environment('local','testing')) throw new LogicException('Research disabled.');
        $ids=[$school,$period,$package,$version];
        $input=$this->cohorts->inspect(...$ids);
        if ($input['status'] !== ScoringCohortService::READY) return ['status'=>$input['status']];
        $manifest=$input['manifest']; $hash=$input['fingerprint'];
        if (!is_string($hash) || !hash_equals($hash,hash('sha256',json_encode($manifest,JSON_THROW_ON_ERROR)))) throw new LogicException('Invalid fingerprint.');
        $output=$this->engine->calculate($manifest);
        $key=hash('sha256',ErbsV1::METHOD.':alpha=1:'.$hash);
        return DB::transaction(function() use($ids,$hash,$manifest,$output,$key) {
            $fresh=$this->cohorts->inspect(...$ids);
            if ($fresh['status'] !== ScoringCohortService::READY || $fresh['fingerprint'] !== $hash) return ['status'=>'stale_input'];
            $table=DB::table('exam_response_research_runs');
            $existing=(clone $table)->where('run_key',$key)->first();
            if ($existing) return ['status'=>'research_only','run_id'=>(int)$existing->id,'reused'=>true];
            $id=$table->insertGetId([
                'school_id'=>$ids[0],'exam_period_id'=>$ids[1],'exam_package_id'=>$ids[2],'exam_version_id'=>$ids[3],
                'algorithm'=>ErbsV1::METHOD,'run_key'=>$key,'input_hash'=>$hash,'status'=>'research_only',
                'input_snapshot'=>json_encode($manifest,JSON_THROW_ON_ERROR),'output_snapshot'=>json_encode($output,JSON_THROW_ON_ERROR),'created_at'=>now('UTC'),
            ]);
            return ['status'=>'research_only','run_id'=>$id,'reused'=>false];
        },3);
    }
}