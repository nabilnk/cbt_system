<?php

declare(strict_types=1);

namespace App\Services\Diagnostics;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use App\Services\Exams\ResultPublicationService;
use App\Services\Scoring\Research\ResponseResearchService;

final class MonitoringScoringContract
{
    public function inspect(): array
    {
        $checks = [];
        $commands = Artisan::all();
        foreach (['cbt:finalize-exams', 'cbt:evaluate-exams', 'cbt:score-regular',
            'cbt:inspect-cohort', 'cbt:response-research'] as $name) {
            $checks['command:'.$name] = isset($commands[$name]);
        }
        $events = app(Schedule::class)->events();
        $scheduled = array_map(static fn ($event) => (string) ($event->command ?? ''), $events);
        foreach (['cbt:finalize-exams', 'cbt:evaluate-exams', 'cbt:score-regular'] as $name) {
            $matches = array_filter($scheduled, static fn ($command) => str_contains($command, $name));
            $checks['schedule:'.$name] = count($matches) === 1;
        }
        $checks['research:not_scheduled'] = !array_filter($scheduled,
            static fn ($command) => str_contains($command, 'cbt:response-research'));
        $routes = [
            'results.publication.form' => 'GET',
            'results.publication.preview' => 'POST',
            'results.publication.publish' => 'POST',
            'results.publication.recalculate' => 'POST',
            'results.publication.history' => 'POST',
            'results.student.show' => 'GET',
        ];
        foreach ($routes as $name => $method) {
            $route = Route::getRoutes()->getByName($name);
            $checks['route:'.$name] = $route !== null && in_array($method, $route->methods(), true);
        }
        $tables = [
            'exam_attempts' => ['evaluation_status', 'evaluated_at'],
            'exam_attempt_questions' => ['normalized_credit', 'evaluation_status'],
            'exam_essay_grades' => ['school_id', 'exam_attempt_id'],
            'exam_regular_scores' => ['school_id', 'exam_attempt_id', 'revision', 'algorithm', 'score', 'essay_grade_watermark'],
            'exam_response_research_runs' => ['school_id', 'run_key', 'input_hash', 'status'],
            'exam_result_publications' => ['school_id', 'exam_version_id', 'planned_revision', 'publication_revision', 'previous_publication_id', 'revision_reason', 'publication_fingerprint'],
            'exam_published_results' => ['school_id', 'publication_id', 'student_id', 'exam_attempt_id', 'regular_score_id', 'score_revision', 'score'],
        ];
        foreach ($tables as $table => $columns) {
            $checks['schema:'.$table] = Schema::hasTable($table) && Schema::hasColumns($table, $columns);
        }
        foreach (['preview', 'publish', 'recalculate', 'history', 'studentResult'] as $method) {
            $checks['publication:'.$method] = method_exists(ResultPublicationService::class, $method);
        }
        $checks['research:service'] = method_exists(ResponseResearchService::class, 'run');
        return $checks;
    }
}