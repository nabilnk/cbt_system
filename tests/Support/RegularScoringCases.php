<?php

namespace Tests\Support;

use App\Enums\QuestionType;
use App\Models\ExamAttempt;
use App\Models\School;
use App\Services\Exams\ExamAnswerEvaluationService;
use App\Services\Exams\ExamQuestionService;
use App\Services\Exams\RegularExamScoringService;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use RuntimeException;

trait RegularScoringCases
{
    private function regularService(): RegularExamScoringService
    {
        return app(RegularExamScoringService::class);
    }

    private function regularCalculate(ExamAttempt $a): string
    {
        return $this->regularService()->calculate((int) $a->school_id, (int) $a->id);
    }

    private function regularRows(ExamAttempt $a)
    {
        return DB::table('exam_regular_scores')->where('school_id', $a->school_id)
            ->where('exam_attempt_id', $a->id)->orderBy('revision');
    }

    private function regularScore(ExamAttempt $a): string
    {
        return number_format((float) $this->regularRows($a)->reorder('revision', 'desc')->first()->score, 2, '.', '');
    }

    private function regularConfigure(string $mode, ?array $weights = null, bool $showResult = false, ?string $publicationMode = null): void
    {
        $data = $this->ref($this->package) + [
            'class_ids' => [$this->classId],
            'duration_minutes' => 90,
            'submit_mode' => 'flexible',
            'navigation_mode' => 'free',
            'scoring_mode' => $mode === 'response_based' ? 'response_based' : 'regular',
            'shuffle_questions' => '0',
            'shuffle_answers' => '1',
            'show_result' => $showResult ? '1' : '0',
            'violation_tolerance' => 2,
        ];
        if ($mode !== 'response_based') {
            $data['weight_mode'] = $mode;
        }
        if ($publicationMode !== null) {
            $data['publication_mode'] = $publicationMode;
        }
        if ($mode === 'by_type') {
            $data['type_weights'] = array_replace(array_fill_keys(array_column(QuestionType::cases(), 'value'), 0), $weights);
        }
        $this->package = $this->config->save($this->admin, $this->package->id, $data);
    }

    private function regularReady(array $types = ['single_choice'], array $answers = ['item_01'], string $mode = 'equal', ?array $weights = null, ?array $points = null, bool $evaluate = true, bool $showResult = false, ?string $publicationMode = null): array
    {
        $this->regularConfigure($mode, $weights, $showResult, $publicationMode);
        $ids = $this->mainTypes($types);
        if ($points !== null) {
            $items = [];
            foreach ($ids as $i => $id) {
                $items[] = ['version_id' => (string) $id, 'weight_points' => $points[$i]];
            }
            $this->package = app(ExamQuestionService::class)->save(
                $this->admin,
                $this->package->id,
                $this->ref($this->package) + ['selection' => json_encode($items, JSON_THROW_ON_ERROR)]
            );
        }
        [$s, $a] = $this->main();
        foreach ($answers as $i => $answer) {
            if ($answer !== null) {
                $this->saveMain($s, $a->fresh(), $i + 1, $answer, $i + 1 < count($types) ? 'next' : 'save');
            }
        }
        $this->sendSubmit($s, $a->fresh())->assertOk();
        if ($evaluate) {
            $this->assertSame('completed', app(ExamAnswerEvaluationService::class)->evaluate($a->school_id, $a->id));
        }
        return [$s, $a->fresh()];
    }

    public function test_individual_publication_uses_official_score_while_session_is_still_open(): void
    {
        [$s, $attempt] = $this->regularReady(evaluate:false, showResult:true, publicationMode:'automatic');
        $this->assertTrue(now('UTC') < $s->ends_at);
        $this->assertDatabaseCount('exam_individual_publications',0);
        $this->artisan('cbt:evaluate-exams')->assertExitCode(0);
        $this->assertDatabaseCount('exam_individual_publications',0);
        $this->artisan('cbt:score-regular')->assertExitCode(0);
        $this->assertSame('unchanged',$this->regularCalculate($attempt));
        $this->assertDatabaseCount('exam_individual_publications',1);
        $this->assertDatabaseCount('exam_result_publications',0);
        $service = app(\App\Services\Exams\ResultPublicationService::class);
        $official = $service->studentResult($this->student,$attempt->id);
        $this->assertSame($this->regularScore($attempt),$official['score']);
        $report = $service->report($this->admin,$s->exam_period_id,$this->package->id,$attempt->exam_version_id);
        $this->assertSame($official['score'],$report['rows'][0]['score']);
        $download = $this->actingAs($this->admin)->get(route('results.report.excel', [
            'period'=>$s->exam_period_id,'package'=>$this->package->id,'version'=>$attempt->exam_version_id,
        ]))->assertOk();
        $path = $download->baseResponse->getFile()->getPathname();
        $book = null;
        try {
            $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($path);
            $this->assertSame((float)$official['score'], (float)$book->getActiveSheet()->getCell('C'.$book->getActiveSheet()->getHighestDataRow())->getValue());
        } finally {
            $book?->disconnectWorksheets();
            @unlink($path);
        }
    }

    public function test_automatic_publication_without_show_result_keeps_score_hidden_from_student(): void
    {
        [, $attempt] = $this->regularReady(evaluate:false, publicationMode:'automatic');
        $this->artisan('cbt:evaluate-exams')->assertExitCode(0);
        $this->artisan('cbt:score-regular')->assertExitCode(0);
        $this->assertDatabaseCount('exam_individual_publications',1);
        $this->actingAs($this->student)->get(route('results.student.show', $attempt->id))->assertNotFound();
        $this->getJson(route('student.dashboard'))->assertOk()->assertExactJson(['available'=>[]]);
    }

    public function test_individual_publication_waits_for_essay_and_keeps_corrected_revision_history(): void
    {
        $this->regularConfigure('equal',showResult:true,publicationMode:'automatic');
        [$session,$attempt,$question] = $this->essayReady(end:false);
        $this->assertSame('waiting',$this->regularCalculate($attempt));
        $this->assertDatabaseCount('exam_individual_publications',0);
        $this->assertTrue(now('UTC') < $session->ends_at);
        $url = $this->essayUrl('store',$attempt,$question);
        $this->actingAs($this->admin)->postJson($url,$this->essayData())->assertRedirect();
        $this->assertDatabaseCount('exam_individual_publications',0);
        $this->artisan('cbt:evaluate-exams')->assertExitCode(0);
        $this->artisan('cbt:score-regular')->assertExitCode(0);
        $this->assertDatabaseCount('exam_individual_publications',1);
        $this->postJson($url,$this->essayData(20,1,'Perbaikan koreksi sintetis'))->assertRedirect();
        $this->assertSame('created',$this->regularCalculate($attempt));
        $history = DB::table('exam_individual_publications')->where('exam_attempt_id',$attempt->id)
            ->orderBy('score_revision')->pluck('score')->map(fn ($score)=>number_format((float)$score,2,'.',''))->all();
        $this->assertSame(['75.00','100.00'],$history);
        $this->assertSame('100.00',app(\App\Services\Exams\ResultPublicationService::class)->studentResult($this->student,$attempt->id)['score']);
    }

    public function test_response_based_publication_waits_for_explicit_cohort_closure(): void
    {
        [$s, $attempt] = $this->regularReady(mode:'response_based',publicationMode:'cohort');
        $scope = [$this->school->id,$s->exam_period_id,$this->package->id,$attempt->exam_version_id];
        $this->travelTo($s->ends_at->addSecond());
        $cohorts = app(\App\Services\Exams\ScoringCohortService::class);
        $this->assertSame('waiting_sessions',$cohorts->inspect(...$scope)['status']);
        $closure = app(\App\Services\Exams\ScoringCohortClosure::class);
        $closure->close($this->admin,$s->exam_period_id,$this->package->id,$attempt->exam_version_id);
        $this->assertDatabaseCount('exam_scoring_cohort_closures',1);
        $this->assertSame('ready',$cohorts->inspect(...$scope)['status']);
    }

    public function test_regular_scoring_equal_and_partial_credit(): void
    {
        [$s, $a] = $this->regularReady(['single_choice', 'multiple_choice'], ['item_01', ['item_01']]);
        $this->assertSame('created', $this->regularCalculate($a));
        $this->assertSame('75.00', $this->regularScore($a));
    }

    public function test_regular_scoring_by_type_uses_published_configuration(): void
    {
        [$s, $a] = $this->regularReady(
            ['single_choice', 'single_choice', 'short_answer'],
            ['item_01', 'item_02', 'EMPAT'],
            'by_type',
            ['single_choice' => 60, 'short_answer' => 40]
        );
        $this->assertSame('created', $this->regularCalculate($a));
        $this->assertSame('70.00', $this->regularScore($a));
    }

    public function test_regular_scoring_individual_weights_from_snapshot(): void
    {
        [$s, $a] = $this->regularReady(['single_choice', 'single_choice'], ['item_01', 'item_02'], 'per_question', points: [1, 3]);
        $this->assertSame('created', $this->regularCalculate($a));
        $this->assertSame('25.00', $this->regularScore($a));
    }

    public function test_regular_scoring_blank_objective_is_zero(): void
    {
        [$s, $a] = $this->regularReady(answers: [null]);
        $this->assertSame('created', $this->regularCalculate($a));
        $this->assertSame('0.00', $this->regularScore($a));
    }

    public function test_regular_scoring_waits_for_essay_and_scheduler_calculates_after_grade(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $this->assertSame('waiting', $this->regularCalculate($a));
        $this->artisan('cbt:score-regular')->assertExitCode(0);
        $this->assertDatabaseCount('exam_regular_scores', 0);
        $this->actingAs($this->admin)->postJson($this->essayUrl('store', $a, $q), $this->essayData())->assertRedirect();
        $this->artisan('cbt:score-regular')->assertExitCode(0);
        $this->assertSame('75.00', $this->regularScore($a));
        $this->assertDatabaseCount('exam_regular_scores', 1);
    }

    public function test_regular_scoring_blank_essay_waits_for_explicit_zero(): void
    {
        [$s, $a, $q] = $this->essayReady(null);
        $this->assertSame('waiting', $this->regularCalculate($a));
        $this->actingAs($this->admin)->postJson($this->essayUrl('store', $a, $q), $this->essayData(0))->assertRedirect();
        $this->assertSame('created', $this->regularCalculate($a));
        $this->assertSame('50.00', $this->regularScore($a));
    }

    public function test_regular_scoring_regrade_same_second_creates_new_revision(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $url = $this->essayUrl('store', $a, $q);
        $this->actingAs($this->admin)->postJson($url, $this->essayData())->assertRedirect();
        $this->assertSame('created', $this->regularCalculate($a));
        $first = $this->regularRows($a)->first();
        $this->postJson($url, $this->essayData(20, 1, 'Synthetic regrade'))->assertRedirect();
        $this->artisan('cbt:score-regular')->assertExitCode(0);
        $this->assertSame('100.00', $this->regularScore($a));
        $this->assertDatabaseCount('exam_regular_scores', 2);
        $this->assertEquals($first, $this->regularRows($a)->first());
        $this->assertSame('unchanged', $this->regularCalculate($a));
        $this->assertDatabaseCount('exam_regular_scores', 2);
    }

    public function test_regular_scoring_idempotent_and_preserves_existing_rows(): void
    {
        [$s, $a] = $this->regularReady();
        $before = $a->fresh()->getRawOriginal();
        $questions = $this->snapshot($a)->map(fn($q) => $q->getRawOriginal())->all();
        $practice = DB::table('exam_practice_answers')->where('exam_attempt_id', $a->id)->orderBy('id')->get();
        $this->assertSame('created', $this->regularCalculate($a));
        $this->assertSame('unchanged', $this->regularCalculate($a));
        $this->assertSame($before, $a->fresh()->getRawOriginal());
        $this->assertSame($questions, $this->snapshot($a)->map(fn($q) => $q->getRawOriginal())->all());
        $this->assertEquals($practice, DB::table('exam_practice_answers')->where('exam_attempt_id', $a->id)->orderBy('id')->get());
        $this->assertDatabaseCount('exam_regular_scores', 1);
    }

    public function test_regular_scoring_skips_active_and_pending_attempts(): void
    {
        [$s, $a] = $this->main();
        $this->assertSame('skipped', $this->regularCalculate($a));
        $this->sendSubmit($s, $a)->assertOk();
        $this->assertSame('skipped', $this->regularCalculate($a));
        $this->assertDatabaseCount('exam_regular_scores', 0);
    }

    public function test_regular_scoring_excludes_response_based(): void
    {
        [$s, $a] = $this->regularReady(mode: 'response_based');
        $this->assertSame('skipped', $this->regularCalculate($a));
        $this->artisan('cbt:score-regular')->assertExitCode(0);
        $this->assertDatabaseCount('exam_regular_scores', 0);
    }

    public function test_regular_scoring_school_scope(): void
    {
        [$s, $a] = $this->regularReady();
        $other = School::factory()->create();
        $this->assertSame('skipped', $this->regularService()->calculate($other->id, $a->id));
        $this->assertDatabaseCount('exam_regular_scores', 0);
    }

    public function test_regular_scoring_rejects_inconsistent_objective_credit(): void
    {
        [$s, $a] = $this->regularReady();
        DB::table('exam_attempt_questions')->where('exam_attempt_id', $a->id)->update(['normalized_credit' => '0.5000000000']);
        $this->artisan('cbt:score-regular', ['--school' => $a->school_id, '--attempt' => $a->id])->assertExitCode(1);
        $this->assertDatabaseCount('exam_regular_scores', 0);
    }

    public function test_regular_scoring_ledger_insert_rolls_back_on_failure(): void
    {
        [$s, $a] = $this->regularReady();
        DB::listen(function (QueryExecuted $event) {
            if (str_contains(strtolower($event->sql), 'insert into') && str_contains($event->sql, 'exam_regular_scores')) {
                throw new RuntimeException('Synthetic scoring insert failure');
            }
        });
        try {
            $this->regularCalculate($a);
            $this->fail('Expected insert failure.');
        } catch (RuntimeException $e) {
            $this->assertSame('Synthetic scoring insert failure', $e->getMessage());
        }
        $this->assertDatabaseCount('exam_regular_scores', 0);
    }

    public function test_regular_scoring_scheduler_and_student_completion_privacy(): void
    {
        [$s, $a] = $this->regularReady();
        $this->artisan('cbt:score-regular')->expectsOutput('Created: 1 | Unchanged: 0 | Waiting: 0 | Skipped: 0 | Failed: 0')->assertExitCode(0);
        $this->artisan('cbt:score-regular')->expectsOutput('Created: 0 | Unchanged: 0 | Waiting: 0 | Skipped: 0 | Failed: 0')->assertExitCode(0);
        $this->get($this->url('completion', $s))->assertOk()->assertDontSee('input_snapshot')->assertDontSee('regular-v1')->assertDontSee('essay_grade_watermark');
        $this->assertDatabaseCount('exam_regular_scores', 1);
    }

    public function test_regular_scoring_targeted_recalculation_rejects_corrupt_ledger(): void
    {
        [$s, $a] = $this->regularReady();
        $this->assertSame('created', $this->regularCalculate($a));
        DB::table('exam_regular_scores')->where('exam_attempt_id', $a->id)->update(['input_hash' => str_repeat('0', 64)]);
        $this->artisan('cbt:score-regular', ['--school' => $a->school_id, '--attempt' => $a->id])->assertExitCode(1);
        $this->assertDatabaseCount('exam_regular_scores', 1);
    }
    public function test_regular_scoring_all_six_types_after_manual_grading(): void
    {
        [$s, $a] = $this->regularReady(['single_choice', 'multiple_choice', 'categorical', 'matching', 'short_answer', 'essay'], [
            'item_01',
            ['item_01'],
            ['item_01' => 'target_01'],
            ['item_01' => 'target_01', 'item_02' => 'target_02'],
            'EMPAT',
            'Jawaban sintetis.',
        ]);
        $this->assertSame('waiting', $this->regularCalculate($a));
        $this->travelTo($s->ends_at->addSecond());
        $q = $this->snapshot($a)->last();
        $this->actingAs($this->admin)->postJson($this->essayUrl('store', $a, $q), $this->essayData())->assertRedirect();
        $this->assertSame('created', $this->regularCalculate($a));
        $this->assertSame('75.00', $this->regularScore($a));
    }

    public function test_regular_scoring_automatic_finalization_pipeline(): void
    {
        [$s, $a] = $this->main();
        $this->travelTo($a->main_deadline_at);
        $this->artisan('cbt:finalize-exams')->assertExitCode(0);
        $this->assertSame(ExamAttempt::AUTO_SUBMITTED, $a->fresh()->status);
        $this->artisan('cbt:evaluate-exams')->assertExitCode(0);
        $this->artisan('cbt:score-regular')->assertExitCode(0);
        $this->assertSame('0.00', $this->regularScore($a));
    }

    public function test_regular_scoring_excludes_historical_null_evaluation(): void
    {
        [$s, $a] = $this->regularReady(evaluate: false);
        // Synthetic historical fixture only; no backfill in the worker.
        DB::table('exam_attempts')->where('id', $a->id)->update(['evaluation_status' => null]);
        $this->assertSame('skipped', $this->regularCalculate($a));
        $this->artisan('cbt:score-regular')->assertExitCode(0);
        $this->assertDatabaseCount('exam_regular_scores', 0);
    }

    public function test_regular_scoring_rejects_inconsistent_essay_projection(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $this->actingAs($this->admin)->postJson($this->essayUrl('store', $a, $q), $this->essayData())->assertRedirect();
        DB::table('exam_attempt_questions')->where('id', $q->id)->update(['normalized_credit' => '0.7500000000']);
        $this->artisan('cbt:score-regular', ['--school' => $a->school_id, '--attempt' => $a->id])->assertExitCode(1);
        $this->assertDatabaseCount('exam_regular_scores', 0);
    }
}
