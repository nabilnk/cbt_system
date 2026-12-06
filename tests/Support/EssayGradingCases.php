<?php

namespace Tests\Support;

use App\Models\ExamAttempt;
use App\Models\ExamAttemptQuestion;
use App\Models\QuestionMedia;
use App\Models\QuestionVersion;
use App\Models\School;
use App\Models\User;
use App\Services\Exams\EssayGradingAccess;
use App\Services\Exams\ExamAnswerEvaluationService;
use App\Services\Questions\RichDocumentService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

trait EssayGradingCases
{
    private function essayReady(?string $answer = 'Jawaban sintetis uraian.', bool $end = true, bool $evaluate = true): array
    {
        $this->mainTypes(['essay', 'single_choice']);
        [$s, $a] = $this->main();
        if ($answer !== null) {
            $this->saveMain($s, $a->fresh(), 1, $answer, 'next');
        }
        $this->saveMain($s, $a->fresh(), 2, 'item_01');
        $this->sendSubmit($s, $a->fresh())->assertOk();
        if ($evaluate) {
            $this->assertSame('completed', app(ExamAnswerEvaluationService::class)->evaluate($a->school_id, $a->id));
        }
        if ($end) {
            $this->travelTo($s->ends_at->addSecond());
        }
        return [$s, $a->fresh(), $this->snapshot($a)->first()];
    }

    private function essayUrl(string $action, ?ExamAttempt $a = null, ?ExamAttemptQuestion $q = null, string $role = 'admin'): string
    {
        $parameters = $a ? [$a->id] : [];
        if ($q) {
            $parameters[] = $q->question_version_id;
        }
        return route($role.'.essay-grading.'.$action, $parameters);
    }

    private function essayData(int $points = 10, int $revision = 0, ?string $reason = null): array
    {
        return ['revision' => $revision, 'points' => ['criterion_01' => $points], 'reason' => $reason];
    }

    private function essayAssign(?int $classId = null): int
    {
        return DB::table('teacher_assignments')->insertGetId([
            'school_id' => $this->school->id,
            'teacher_id' => $this->teacher->id,
            'subject_id' => $this->subjectId,
            'academic_year_id' => $this->period->academic_year_id,
            'semester_id' => $this->semesterId,
            'school_class_id' => $classId ?? $this->classId,
            'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_essay_grading_admin_list_and_detail_show_pinned_rubric(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $this->actingAs($this->admin)->get($this->essayUrl('index'))->assertOk()
            ->assertSee($this->student->name)->assertSee('0/1 uraian dikoreksi');
        $this->get($this->essayUrl('show', $a))->assertOk()->assertSee('Jawaban sintetis uraian.')
            ->assertSee('Konsep')->assertSee('Pedoman')->assertSee('Maksimal 20 poin')
            ->assertDontSee('normalized_credit')->assertDontSee('scoring_config');
        $this->assertDatabaseCount('exam_essay_grades', 0);
    }

    public function test_essay_grading_initial_credit_preserves_answer_and_attempt(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $before = $q->getRawOriginal();
        $objective = $this->snapshot($a)->last()->getRawOriginal();
        $attempt = $a->getRawOriginal();
        $this->actingAs($this->admin)->postJson($this->essayUrl('store', $a, $q), $this->essayData())
            ->assertRedirect($this->essayUrl('show', $a));
        $q = $q->fresh();
        $this->assertSame('0.5000000000', $q->normalized_credit);
        $this->assertSame(ExamAttemptQuestion::EVALUATED, $q->evaluation_status);
        $this->assertNotNull($q->evaluated_at);
        $except = ['evaluation_status', 'normalized_credit', 'evaluated_at'];
        $this->assertSame(Arr::except($before, $except), Arr::except($q->getRawOriginal(), $except));
        $this->assertSame($objective, $this->snapshot($a)->last()->getRawOriginal());
        $this->assertSame($attempt, $a->fresh()->getRawOriginal());
        $this->assertDatabaseHas('exam_essay_grades', ['exam_attempt_id' => $a->id, 'actor_id' => $this->admin->id, 'revision' => 1]);
        $this->get($this->essayUrl('show', $a))->assertOk()->assertSee('1/1 uraian dikoreksi')->assertSee('Revisi 1');
    }

    public function test_essay_grading_regrade_appends_history(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $url = $this->essayUrl('store', $a, $q);
        $this->actingAs($this->admin)->postJson($url, $this->essayData())->assertRedirect();
        $first = DB::table('exam_essay_grades')->first();
        $this->travelTo(now('UTC')->addMinute());
        $this->postJson($url, $this->essayData(20, 1, 'Rubrik diperiksa ulang.'))->assertRedirect();
        $this->assertDatabaseCount('exam_essay_grades', 2);
        $this->assertEquals($first, DB::table('exam_essay_grades')->where('id', $first->id)->first());
        $this->assertSame('1.0000000000', $q->fresh()->normalized_credit);
        $this->get($this->essayUrl('show', $a))->assertOk()->assertSee('Rubrik diperiksa ulang.')->assertSee('Revisi 2');
    }

    public function test_essay_grading_rejects_stale_revision(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $url = $this->essayUrl('store', $a, $q);
        $this->actingAs($this->admin)->postJson($url, $this->essayData())->assertRedirect();
        $this->postJson($url, $this->essayData(15, 0, 'Koreksi lain'))->assertStatus(409);
        $this->assertDatabaseCount('exam_essay_grades', 1);
        $this->assertSame('0.5000000000', $q->fresh()->normalized_credit);
    }

    public function test_essay_grading_regrade_requires_reason_and_changed_points(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $url = $this->essayUrl('store', $a, $q);
        $this->actingAs($this->admin)->postJson($url, $this->essayData())->assertRedirect();
        $this->postJson($url, $this->essayData(15, 1))->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($url, $this->essayData(10, 1, 'Tidak berubah'))->assertUnprocessable();
        $this->assertDatabaseCount('exam_essay_grades', 1);
    }

    public function test_essay_grading_rejects_invalid_points_and_keys(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $url = $this->essayUrl('store', $a, $q);
        $this->actingAs($this->admin);
        foreach ([-1, 21, 2.5, 'abc'] as $points) {
            $this->postJson($url, ['revision' => 0, 'points' => ['criterion_01' => $points]])->assertUnprocessable();
        }
        $this->postJson($url, ['revision' => 0, 'points' => ['criterion_02' => 10]])->assertUnprocessable();
        $this->postJson($url, ['revision' => 0, 'points' => ['criterion_01' => 10, 'criterion_02' => 1]])->assertUnprocessable();
        $this->postJson($url, ['revision' => 0, 'points' => []])->assertUnprocessable();
        $this->assertDatabaseCount('exam_essay_grades', 0);
        $this->assertNull($q->fresh()->normalized_credit);
    }

    public function test_essay_grading_empty_answer_can_only_receive_zero(): void
    {
        [$s, $a, $q] = $this->essayReady(null);
        $url = $this->essayUrl('store', $a, $q);
        $this->actingAs($this->admin)->postJson($url, $this->essayData(1))->assertUnprocessable();
        $this->postJson($url, $this->essayData(0))->assertRedirect();
        $this->assertSame('0.0000000000', $q->fresh()->normalized_credit);
        $this->assertNull($q->fresh()->answer);
    }

    public function test_essay_grading_teacher_assignment_allows_read_and_write(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $this->essayAssign();
        $this->actingAs($this->teacher)->get($this->essayUrl('index', role: 'teacher'))->assertOk()->assertSee($this->student->name);
        $this->get($this->essayUrl('show', $a, role: 'teacher'))->assertOk();
        $this->postJson($this->essayUrl('store', $a, $q, 'teacher'), $this->essayData())->assertRedirect();
        $this->assertDatabaseHas('exam_essay_grades', ['actor_id' => $this->teacher->id, 'revision' => 1]);
    }

    public function test_essay_grading_supervisor_without_assignment_cannot_access(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $this->actingAs($this->teacher)->get($this->essayUrl('index', role: 'teacher'))->assertOk()->assertDontSee($this->student->name);
        $this->getJson($this->essayUrl('show', $a, role: 'teacher'))->assertNotFound();
        $this->postJson($this->essayUrl('store', $a, $q, 'teacher'), $this->essayData())->assertNotFound();
        $this->assertDatabaseCount('exam_essay_grades', 0);
    }

    public function test_essay_grading_revoked_assignment_denies_stale_form(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $assignment = $this->essayAssign();
        $this->actingAs($this->teacher)->get($this->essayUrl('show', $a, role: 'teacher'))->assertOk();
        DB::table('teacher_assignments')->where('id', $assignment)->update(['is_active' => false]);
        $this->postJson($this->essayUrl('store', $a, $q, 'teacher'), $this->essayData())->assertNotFound();
        $this->assertDatabaseCount('exam_essay_grades', 0);
    }

    public function test_essay_grading_assignment_to_other_class_is_not_enough(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $class = app(\App\Services\Academic\MasterCatalogService::class)->saveSchoolClass($this->school, [
            'academic_year_id' => $this->period->academic_year_id, 'grade' => 10, 'name' => 'B', 'is_active' => true,
        ]);
        $this->essayAssign($class->id);
        $this->actingAs($this->teacher)->getJson($this->essayUrl('show', $a, role: 'teacher'))->assertNotFound();
    }

    public function test_essay_grading_school_isolation_at_service_boundary(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $other = User::factory()->for(School::factory()->create())->admin()->create();
        $this->expectException(NotFoundHttpException::class);
        app(EssayGradingAccess::class)->record($other, $a->id);
    }

    public function test_essay_grading_student_cannot_access_staff_routes(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $this->actingAs($this->student)->getJson($this->essayUrl('index'))->assertForbidden();
        $this->getJson($this->essayUrl('show', $a, role: 'teacher'))->assertForbidden();
        $this->postJson($this->essayUrl('store', $a, $q), $this->essayData())->assertForbidden();
        $this->assertDatabaseCount('exam_essay_grades', 0);
    }

    public function test_essay_grading_closed_session_required(): void
    {
        [$s, $a, $q] = $this->essayReady(end: false);
        $this->actingAs($this->admin)->getJson($this->essayUrl('show', $a))->assertNotFound();
        $this->postJson($this->essayUrl('store', $a, $q), $this->essayData())->assertNotFound();
        $this->travelTo($s->ends_at);
        $this->get($this->essayUrl('show', $a))->assertOk();
    }

    public function test_essay_grading_requires_completed_automatic_evaluation(): void
    {
        [$s, $a, $q] = $this->essayReady(evaluate: false);
        $this->actingAs($this->admin)->getJson($this->essayUrl('show', $a))->assertNotFound();
        $this->postJson($this->essayUrl('store', $a, $q), $this->essayData())->assertNotFound();
    }

    public function test_essay_grading_rejects_objective_question_target(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $objective = $this->snapshot($a)->last();
        $this->actingAs($this->admin)->postJson($this->essayUrl('store', $a, $objective), $this->essayData())->assertNotFound();
        $this->assertDatabaseCount('exam_essay_grades', 0);
        $this->assertSame('1.0000000000', $objective->fresh()->normalized_credit);
    }

    public function test_essay_grading_filter_completion_and_search(): void
    {
        [$s, $a, $q] = $this->essayReady();
        $index = $this->essayUrl('index');
        $this->actingAs($this->admin)->get($index.'?status=pending&session='.$s->id.'&exam='.$a->exam_version_id)
            ->assertOk()->assertSee($this->student->name);
        $this->get($index.'?search=nonexistent-synthetic-student')->assertOk()->assertDontSee($this->student->name);
        $this->postJson($this->essayUrl('store', $a, $q), $this->essayData())->assertRedirect();
        $this->get($index.'?status=pending')->assertOk()->assertDontSee($this->student->name);
        $this->get($index.'?status=completed')->assertOk()->assertSee($this->student->name);
    }

    public function test_essay_grading_transaction_rolls_back_ledger_on_projection_failure(): void
    {
        [$s, $a, $q] = $this->essayReady();
        ExamAttemptQuestion::updating(fn () => throw new \RuntimeException('Synthetic grading write failure'));
        $this->actingAs($this->admin)->postJson($this->essayUrl('store', $a, $q), $this->essayData())->assertStatus(500);
        $this->assertDatabaseCount('exam_essay_grades', 0);
        $this->assertSame(ExamAttemptQuestion::PENDING_MANUAL, $q->fresh()->evaluation_status);
        $this->assertNull($q->fresh()->normalized_credit);
    }

    public function test_essay_grading_private_media_is_scoped(): void
    {
        [$versionId] = $this->mainTypes(['essay']);
        $v = QuestionVersion::query()->findOrFail($versionId);
        // Synthetic fixture only, following existing main media test pattern.
        $file = new QuestionMedia();
        $file->forceFill(['school_id' => $this->school->id, 'subject_id' => $this->subjectId,
            'origin_question_id' => $v->question_id, 'created_by' => $this->admin->id,
            'path' => 'test/essay.png', 'mime' => 'image/png', 'bytes' => 68, 'width' => 1, 'height' => 1]);
        $file->save();
        Storage::disk('question_media')->put($file->path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+XvFEAAAAASUVORK5CYII='));
        $source = '::image '.$file->id.' Diagram';
        $plain = app(RichDocumentService::class)->parse($source)['plain'];
        $v->prompt = $plain;
        $v->rich_content = ['prompt' => ['source' => $source, 'plain' => $plain]];
        $v->save();
        $unused = $file->replicate(); $unused->path = 'test/unused-essay.png'; $unused->save();
        Storage::disk('question_media')->put($unused->path, 'fixture');
        [$s, $a] = $this->main();
        $this->sendSubmit($s, $a)->assertOk();
        $this->assertSame('completed', app(ExamAnswerEvaluationService::class)->evaluate($a->school_id, $a->id));
        $this->travelTo($s->ends_at->addSecond());
        $url = route('admin.essay-grading.media', [$a->id, $v->id, $file->id]);
        $this->actingAs($this->admin)->get($this->essayUrl('show', $a))->assertOk()->assertSee($url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->getJson(route('admin.essay-grading.media', [$a->id, $v->id, $unused->id]))->assertNotFound();
        $this->actingAs($this->teacher)->getJson(route('teacher.essay-grading.media', [$a->id, $v->id, $file->id]))->assertNotFound();
    }

    public function test_essay_grading_student_answer_is_escaped_and_evaluator_stays_idempotent(): void
    {
        [$s, $a, $q] = $this->essayReady('<script>alert(1)</script>');
        $this->actingAs($this->admin)->get($this->essayUrl('show', $a))->assertOk()
            ->assertSee('<script>alert(1)</script>')->assertDontSee('<script>alert(1)</script>', false);
        $this->postJson($this->essayUrl('store', $a, $q), $this->essayData())->assertRedirect();
        $this->assertSame('skipped', app(ExamAnswerEvaluationService::class)->evaluate($a->school_id, $a->id));
        $this->assertSame('0.5000000000', $q->fresh()->normalized_credit);
        $this->assertDatabaseCount('exam_essay_grades', 1);
    }
}