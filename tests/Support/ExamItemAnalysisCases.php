<?php

namespace Tests\Support;

use App\Models\School;
use App\Services\Exams\ExamAnswerEvaluationService;
use App\Services\Exams\ExamItemAnalysisService;
use Illuminate\Database\Eloquent\ModelNotFoundException;

trait ExamItemAnalysisCases
{
    private function itemAnalysis(?int $version = null): array
    {
        return app(ExamItemAnalysisService::class)->inspect($this->school->id, $this->period->id,
            $this->package->id, $version ?? $this->exam($this->package)->id);
    }

    public function test_item_analysis_merges_actual_sessions(): void
    {
        [$s, $a] = $this->regularReady();
        $other = $this->studentIn($this->classId);
        $s2 = $this->cohortPlan($other);
        $this->travelTo($s->ends_at->addSecond());
        $this->assertSame('waiting_sessions', $this->itemAnalysis()['status']);
        $this->cohortTake($s2, $other);
        $this->travelTo($s2->ends_at);
        $r = $this->itemAnalysis();
        $this->assertSame('ready', $r['status']);
        $this->assertSame(2, $r['summary']['participants']);
        $this->assertSame('0.5000000000', $r['items'][0]['mean_credit']);
        $this->assertSame(1, $r['items'][0]['full_credit_count']);
        $this->assertSame(1, $r['items'][0]['zero_nonblank_count']);
    }

    public function test_item_analysis_waits_for_session_end(): void
    {
        [$s, $a] = $this->regularReady();
        $r = $this->itemAnalysis();
        $this->assertSame('waiting_sessions', $r['status']);
        foreach (['items', 'summary', 'cohort_fingerprint', 'analysis_fingerprint'] as $key) {
            $this->assertNull($r[$key]);
        }
        $this->travelTo($s->ends_at);
        $this->assertSame('ready', $this->itemAnalysis()['status']);
    }

    public function test_item_analysis_waits_for_evaluation(): void
    {
        [$s, $a] = $this->regularReady(evaluate: false);
        $this->travelTo($s->ends_at);
        $r = $this->itemAnalysis();
        $this->assertSame('waiting_evaluation', $r['status']);
        $this->assertNull($r['items']);
        $this->assertSame('completed', app(ExamAnswerEvaluationService::class)->evaluate($a->school_id, $a->id));
        $this->assertSame('ready', $this->itemAnalysis()['status']);
    }

    public function test_item_analysis_manual_grading_and_regrade_changes_fingerprint(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $this->assertSame('waiting_manual', $this->itemAnalysis()['status']);
        $url = $this->essayUrl('store', $a, $q);
        $this->actingAs($this->admin)->postJson($url, $this->essayData())->assertRedirect();
        $first = $this->itemAnalysis();
        $this->assertSame('0.5000000000', array_column($first['items'], null, 'type')['essay']['mean_credit']);
        $this->postJson($url, $this->essayData(20, 1, 'Rubrik diperiksa ulang.'))->assertRedirect();
        $next = $this->itemAnalysis();
        $this->assertSame('1.0000000000', array_column($next['items'], null, 'type')['essay']['mean_credit']);
        $this->assertNotSame($first['cohort_fingerprint'], $next['cohort_fingerprint']);
        $this->assertNotSame($first['analysis_fingerprint'], $next['analysis_fingerprint']);
    }

    public function test_item_analysis_absent_blank_and_partial_credit(): void
    {
        $this->studentIn($this->classId);
        [$s, $a] = $this->regularReady(['single_choice', 'multiple_choice'], [null, ['item_01']]);
        $this->travelTo($s->ends_at);
        $r = $this->itemAnalysis();
        $this->assertSame(2, $r['cohort_summary']['roster']);
        $this->assertSame(1, $r['summary']['participants']);
        $items = array_column($r['items'], null, 'type');
        $this->assertSame(1, $items['single_choice']['blank_count']);
        $this->assertSame(0, $items['single_choice']['zero_nonblank_count']);
        $this->assertSame(1, $items['multiple_choice']['partial_credit_count']);
        $this->assertSame('0.5000000000', $items['multiple_choice']['mean_credit']);
    }

    public function test_item_analysis_read_only_and_stable_fingerprint(): void
    {
        [$s, $a] = $this->regularReady(mode: 'response_based');
        $this->travelTo($s->ends_at);
        $before = $a->fresh()->getRawOriginal();
        $questions = $this->snapshot($a)->map(fn ($q) => $q->getRawOriginal())->all();
        $first = $this->itemAnalysis();
        $this->assertSame('ready', $first['status']);
        $this->assertSame($this->cohortInspect()['fingerprint'], $first['cohort_fingerprint']);
        $this->travelTo(now('UTC')->addMinute());
        $this->assertSame($first, $this->itemAnalysis());
        $this->assertSame($before, $a->fresh()->getRawOriginal());
        $this->assertSame($questions, $this->snapshot($a)->map(fn ($q) => $q->getRawOriginal())->all());
        $this->assertDatabaseCount('exam_regular_scores', 0);
        $this->assertDatabaseCount('exam_essay_grades', 0);
        $this->assertArrayNotHasKey('manifest', $first);
        $this->assertArrayNotHasKey('responses', $first);
    }

    public function test_item_analysis_wrong_school_rejected(): void
    {
        [$s, $a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $other = School::factory()->create();
        $this->expectException(ModelNotFoundException::class);
        app(ExamItemAnalysisService::class)->inspect($other->id,
            $this->period->id, $this->package->id, $a->exam_version_id);
    }

    public function test_item_analysis_cli_summary_only(): void
    {
        [$s, $a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $r = $this->itemAnalysis();
        $this->artisan('cbt:inspect-item-analysis', ['--school' => $this->school->id,
            '--period' => $this->period->id, '--package' => $this->package->id, '--exam-version' => $a->exam_version_id])
            ->expectsOutput(json_encode(['status' => 'ready', 'summary' => $r['summary']], JSON_THROW_ON_ERROR))
            ->assertExitCode(0);
        $this->artisan('cbt:inspect-item-analysis')->assertExitCode(1);
    }
}