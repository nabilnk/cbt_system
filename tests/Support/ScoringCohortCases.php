<?php

namespace Tests\Support;

use App\Models\ExamAttempt;
use App\Models\ExamSession;
use App\Models\School;
use App\Models\User;
use App\Services\Exams\ExamAnswerEvaluationService;
use App\Services\Exams\ScoringCohortService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

trait ScoringCohortCases
{
    private function cohortInspect(?int $version = null): array
    {
        return app(ScoringCohortService::class)->inspect(
            $this->school->id,
            $this->period->id,
            $this->package->id,
            $version ?? $this->exam($this->package)->id
        );
    }

    private function cohortPlan(User $student, bool $schedule = true): ExamSession
    {
        $s = $this->save([
            'code' => 'S2',
            'name' => 'Sesi susulan',
            'starts_at' => '2026-12-03T08:00',
            'ends_at' => '2026-12-03T10:00',
            'enrollment_mode' => 'selected',
            'student_ids' => [$student->id]
        ]);
        return $schedule ? $this->sessions->schedule($this->admin, $s->id, $this->scheduleData($s)) : $s;
    }

    private function cohortTake(ExamSession $s, User $student, string $answer = 'item_02'): ExamAttempt
    {
        $token = $this->issue($s)['token'];
        $this->student = $student;
        $this->browser = Str::random(40);
        $this->switchBrowser($this->browser);
        $this->actingAs($student);
        $this->travelTo($s->starts_at);
        $this->admit($s, $token);
        $this->prepared($s);
        $a = ExamAttempt::query()->where('exam_session_id', $s->id)->where('student_id', $student->id)->sole();
        $this->postJson($this->url('practice.start', $s), ['attempt_id' => $a->id, 'confirm' => 1])->assertRedirect();
        $this->postJson($this->url('practice.finish', $s), [
            'attempt_id' => $a->id,
            'revision' => $a->fresh()->practice_revision,
            'confirm' => 1
        ])->assertRedirect();
        $this->postJson($this->url('main.start', $s), $this->startData($a))->assertRedirect();
        $this->saveMain($s, $a->fresh(), 1, $answer);
        $this->sendSubmit($s, $a->fresh())->assertOk();
        $this->assertSame('completed', app(ExamAnswerEvaluationService::class)->evaluate($a->school_id, $a->id));
        return $a->fresh();
    }

    public function test_cohort_merges_two_real_sessions(): void
    {
        [$s, $a] = $this->regularReady();
        $other = $this->studentIn($this->classId);
        $s2 = $this->cohortPlan($other);
        $this->travelTo($s->ends_at->addSecond());
        $this->assertSame('waiting_sessions', $this->cohortInspect()['status']);
        $b = $this->cohortTake($s2, $other);
        $this->travelTo($s2->ends_at);
        $r = $this->cohortInspect();
        $this->assertSame('ready', $r['status']);
        $this->assertSame(2, $r['summary']['eligible']);
        $this->assertSame(2, $r['summary']['scheduled_sessions']);
        $this->assertSame([$a->id, $b->id], array_column($r['manifest']['responses'], 'attempt_id'));
        $this->assertSame('1.0000000000', $r['manifest']['responses'][0]['cells'][0]['credit']);
        $this->assertSame('0.0000000000', $r['manifest']['responses'][1]['cells'][0]['credit']);
    }

    public function test_cohort_waits_for_session_end_even_after_submission(): void
    {
        [$s, $a] = $this->regularReady();
        $r = $this->cohortInspect();
        $this->assertSame('waiting_sessions', $r['status']);
        $this->assertNull($r['manifest']);
        $this->travelTo($s->ends_at);
        $this->assertSame('ready', $this->cohortInspect()['status']);
    }

    public function test_cohort_draft_blocks_and_cancelled_is_excluded(): void
    {
        [$s, $a] = $this->regularReady();
        $s2 = $this->cohortPlan($this->studentIn($this->classId), false);
        $this->travelTo($s->ends_at);
        $this->assertSame('waiting_sessions', $this->cohortInspect()['status']);
        $this->sessions->cancel($this->admin, $s2->id, $this->scheduleData($s2));
        $r = $this->cohortInspect();
        $this->assertSame('ready', $r['status']);
        $this->assertSame(1, $r['summary']['cancelled_sessions']);
        $this->assertSame(1, $r['summary']['roster']);
    }

    public function test_cohort_absent_student_is_not_a_zero_response(): void
    {
        $this->studentIn($this->classId);
        [$s, $a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $r = $this->cohortInspect();
        $this->assertSame(2, $r['summary']['roster']);
        $this->assertSame(1, $r['summary']['not_started']);
        $this->assertCount(1, $r['manifest']['responses']);
    }

    public function test_cohort_blank_and_partial_credit_are_distinct(): void
    {
        [$s, $a] = $this->regularReady(['single_choice', 'multiple_choice'], [null, ['item_01']]);
        $this->travelTo($s->ends_at);
        $cells = $this->cohortInspect()['manifest']['responses'][0]['cells'];
        $byType = array_column($cells, null, 'type');
        $this->assertTrue($byType['single_choice']['blank']);
        $this->assertSame('0.0000000000', $byType['single_choice']['credit']);
        $this->assertFalse($byType['multiple_choice']['blank']);
        $this->assertSame('0.5000000000', $byType['multiple_choice']['credit']);
    }

    public function test_cohort_pending_evaluation_is_not_excluded(): void
    {
        [$s, $a] = $this->regularReady(evaluate: false);
        $this->travelTo($s->ends_at);
        $r = $this->cohortInspect();
        $this->assertSame('waiting_evaluation', $r['status']);
        $this->assertNull($r['manifest']);
        $this->assertSame('completed', app(ExamAnswerEvaluationService::class)->evaluate($a->school_id, $a->id));
        $this->assertSame('ready', $this->cohortInspect()['status']);
    }

    public function test_cohort_historical_null_evaluation_blocks(): void
    {
        [$s, $a] = $this->regularReady(evaluate: false);
        DB::table('exam_attempts')->where('id', $a->id)->update(['evaluation_status' => null]);
        $this->travelTo($s->ends_at);
        $this->assertSame('waiting_evaluation', $this->cohortInspect()['status']);
    }

    public function test_cohort_waits_for_manual_grade_and_fingerprint_changes_on_regrade(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $this->assertSame('waiting_manual', $this->cohortInspect()['status']);
        $url = $this->essayUrl('store', $a, $q);
        $this->actingAs($this->admin)->postJson($url, $this->essayData())->assertRedirect();
        $first = $this->cohortInspect();
        $this->assertSame('ready', $first['status']);
        $this->postJson($url, $this->essayData(20, 1, 'Rubrik diperiksa ulang.'))->assertRedirect();
        $next = $this->cohortInspect();
        $this->assertSame('ready', $next['status']);
        $this->assertNotSame($first['fingerprint'], $next['fingerprint']);
        $this->assertSame(2, array_column($next['manifest']['responses'][0]['cells'], null, 'type')['essay']['essay_revision']);
    }

    public function test_cohort_read_only_and_stable_fingerprint(): void
    {
        [$s, $a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $before = $a->fresh()->getRawOriginal();
        $questions = $this->snapshot($a)->map(fn($q) => $q->getRawOriginal())->all();
        $first = $this->cohortInspect();
        $this->travelTo(now('UTC')->addMinute());
        $this->assertSame($first, $this->cohortInspect());
        $this->assertSame($before, $a->fresh()->getRawOriginal());
        $this->assertSame($questions, $this->snapshot($a)->map(fn($q) => $q->getRawOriginal())->all());
        $this->assertDatabaseCount('exam_regular_scores', 0);
        $this->assertDatabaseCount('exam_essay_grades', 0);
    }

    public function test_cohort_response_based_does_not_create_regular_score(): void
    {
        [$s, $a] = $this->regularReady(mode: 'response_based');
        $this->travelTo($s->ends_at);
        $r = $this->cohortInspect();
        $this->assertSame('ready', $r['status']);
        $this->assertSame('response_based', $r['manifest']['scoring_mode']);
        $this->assertDatabaseCount('exam_regular_scores', 0);
    }

    public function test_cohort_wrong_school_is_rejected(): void
    {
        [$s, $a] = $this->regularReady();
        $other = School::factory()->create();
        $this->expectException(ModelNotFoundException::class);
        app(ScoringCohortService::class)->inspect($other->id, $this->period->id, $this->package->id, $a->exam_version_id);
    }

    public function test_cohort_wrong_package_version_pair_is_rejected(): void
    {
        [$s, $a] = $this->regularReady();
        $other = $this->package();
        $this->expectException(ModelNotFoundException::class);
        app(ScoringCohortService::class)->inspect($this->school->id, $this->period->id, $other->id, $a->exam_version_id);
    }

    public function test_cohort_corrupt_credit_is_rejected(): void
    {
        [$s, $a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        DB::table('exam_attempt_questions')->where('exam_attempt_id', $a->id)->update(['normalized_credit' => '0.2']);
        $this->expectException(LogicException::class);
        $this->cohortInspect();
    }

    public function test_cohort_duplicate_roster_is_rejected(): void
    {
        [$s, $a] = $this->regularReady();
        $s2 = $this->cohortPlan($this->studentIn($this->classId));
        // Deliberate invalid fixture, bypassing scheduling conflict guard.
        DB::table('exam_session_participants')->where('exam_session_id', $s2->id)->update(['student_id' => $a->student_id]);
        $this->travelTo($s2->ends_at);
        $this->expectException(LogicException::class);
        $this->cohortInspect();
    }

    public function test_cohort_no_scheduled_sessions_has_no_eligible(): void
    {
        $this->publishPackage();
        $r = $this->cohortInspect();
        $this->assertSame('no_eligible', $r['status']);
        $this->assertSame(0, $r['summary']['roster']);
        $this->assertNull($r['manifest']);
    }

    public function test_cohort_cli_only_outputs_summary(): void
    {
        [$s, $a] = $this->regularReady();
        $this->travelTo($s->ends_at);
        $r = $this->cohortInspect();

        $this->artisan('cbt:inspect-cohort', [
            '--school' => $this->school->id,
            '--period' => $this->period->id,
            '--package' => $this->package->id,
            '--exam-version' => $a->exam_version_id,
        ])
            ->expectsOutput(json_encode([
                'status' => 'ready',
                'summary' => $r['summary'],
            ], JSON_THROW_ON_ERROR))
            ->assertExitCode(0);

        $this->artisan('cbt:inspect-cohort')
            ->assertExitCode(1);
    }
}