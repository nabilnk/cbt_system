<?php
namespace App\Console\Commands;
use App\Services\Exams\ExamSubmissionService;
use Illuminate\Console\Command;
class FinalizeExamAttempts extends Command
{
    protected $signature='cbt:finalize-exams';
    protected $description='Finalize due practice and main exam attempts without student requests';
    public function handle(ExamSubmissionService $service): int
    {
        $counts=$service->sweep();
        $this->info('Main: '.$counts['main'].' | Practice: '.$counts['practice'].' | Failed: '.$counts['failed']);
        return $counts['failed']===0?self::SUCCESS:self::FAILURE;
    }
}