<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

final class InspectReportingFinishing extends Command
{
    protected $signature = 'cbt:inspect-reporting-finishing';
    protected $description = 'Inspect reporting and finishing metadata contracts (local/testing only)';

    public function handle(): int
    {
        if (!app()->environment(['local', 'testing'])) {
            $this->error('This diagnostic is restricted to local/testing.');
            return self::FAILURE;
        }

        $checks = [];
        $routes = [
            'admin.dashboard' => 'GET',
            'admin.settings.edit' => 'GET',
            'admin.settings.update' => 'PATCH',
            'admin.settings.hub' => 'GET',
            'admin.exam-sessions.index' => 'GET',
            'admin.exam-sessions.cards' => 'GET',
            'results.publication.form' => 'GET',
            'results.report' => 'GET',
            'results.analysis' => 'GET',
            'results.report.excel' => 'GET',
            'results.analysis.excel' => 'GET',
            'results.student.show' => 'GET',
        ];
        foreach ($routes as $name => $verb) {
            $route = Route::getRoutes()->getByName($name);
            $checks['Route '.$name.' '.$verb] = $route !== null
                && in_array($verb, $route->methods(), true);
        }

        $views = [
            'layouts.staff', 'dashboard.index', 'results.report',
            'results.analysis', 'admin.exam-cards.print',
            'admin.partials.dashboard-analytics', 'admin.settings-hub',
        ];
        foreach ($views as $view) {
            $checks['View '.$view] = View::exists($view);
        }

        $methods = [
            [\App\Services\Exams\ResultPublicationService::class, 'report'],
            [\App\Services\Exams\AnswerAnalysisReportService::class, 'report'],
            [\App\Services\Exams\ExamItemAnalysisService::class, 'inspect'],
            [\App\Services\Exams\ItemStatisticsCalculator::class, 'calculate'],
            [\App\Services\Diagnostics\AdminDashboardAnalytics::class, 'summarize'],
            [\App\Http\Controllers\ReportExcelExportController::class, 'results'],
            [\App\Http\Controllers\ReportExcelExportController::class, 'analysis'],
            [\App\Http\Controllers\Admin\ExamParticipantCardController::class, '__invoke'],
        ];
        foreach ($methods as [$class, $method]) {
            $checks[$class.'::'.$method] = class_exists($class)
                && method_exists($class, $method)
                && (new \ReflectionMethod($class, $method))->isPublic();
        }
        $checks['PhpSpreadsheet XLSX writer'] = class_exists(\PhpOffice\PhpSpreadsheet\Writer\Xlsx::class);

        $rows = [];
        foreach ($checks as $label => $passed) {
            $rows[] = [$label, $passed ? 'PASS' : 'FAIL'];
        }
        $this->table(['Metadata contract', 'Status'], $rows);
        $failed = count(array_filter($checks, static fn (bool $passed): bool => !$passed));
        $this->line(sprintf('%d/%d metadata checks passed.', count($checks) - $failed, count($checks)));
        $this->warn('Metadata only; runtime, authorization, data integrity and visual QA remain separate.');
        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}