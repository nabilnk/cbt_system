<?php
namespace App\Console\Commands;
use App\Models\School;
use App\Services\Exams\ExamEngineAuditService;
use Illuminate\Console\Command;

class AuditExamEngine extends Command
{
    protected $signature='cbt:audit-exam-engine {--school= : Optional numeric school ID}';
    protected $description='Check exam attempt integrity without modifying data';
    public function handle(ExamEngineAuditService $service): int
    {
        $option=$this->option('school');
        if($option!==null && (!ctype_digit((string)$option) || (int)$option<1 || !School::query()->whereKey((int)$option)->exists())){
            $this->error('School ID tidak valid.');
            return self::FAILURE;
        }
        $r=$service->audit($option===null?null:(int)$option);
        foreach($r['issues'] as $i) $this->warn('School #'.$i['school_id'].' | Attempt #'.$i['attempt_id'].' | '.$i['code']);
        $this->info('Checked: '.$r['checked'].' | Invalid: '.$r['invalid'].' | Due: '.$r['due']);
        if($r['invalid']>count($r['issues'])) $this->warn('Hanya 100 temuan pertama ditampilkan.');
        if($r['due']>0) $this->warn('Ada attempt kedaluwarsa menunggu finalizer.');
        return $r['invalid']===0 && $r['due']===0?self::SUCCESS:self::FAILURE;
    }
}