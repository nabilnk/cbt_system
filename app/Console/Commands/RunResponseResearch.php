<?php

declare(strict_types=1);
namespace App\Console\Commands;
use App\Services\Scoring\Research\ResponseResearchService;
use Illuminate\Console\Command;
use Throwable;
final class RunResponseResearch extends Command
{
    protected $signature='cbt:response-research {--school=} {--period=} {--package=} {--exam-version=}';
    protected $description='Run isolated response scoring research (local/testing only)';
    public function handle(ResponseResearchService $service): int
    {
        $ids=[];
        foreach (['school','period','package','exam-version'] as $name) {
            $id=filter_var($this->option($name),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if ($id===false) { $this->error('Four positive identifiers required.'); return self::FAILURE; }
            $ids[]=$id;
        }
        try { $result=$service->run(...$ids); $this->line(json_encode($result,JSON_THROW_ON_ERROR)); return $result['status']==='research_only'?self::SUCCESS:self::FAILURE; }
        catch(Throwable) { $this->error('Research unavailable or input invalid.'); return self::FAILURE; }
    }
}