<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\School;
use App\Models\User;
use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use App\Services\Questions\QuestionBankService;
use App\Services\Questions\QuestionCreditService;
use App\Services\Teachers\TeacherAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class WrittenQuestionEditorTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $admin;
    private User $teacher;
    private int $subjectId;
    private QuestionBankService $bank;
    private QuestionCreditService $credit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(
            \App\Http\Middleware\RequireQuestionRevision::class,
            \Tests\Support\LegacyQuestionRevisionMiddleware::class
        );
        $this->withoutVite();
        $this->school = School::factory()->create();
        $this->admin = User::factory()->for($this->school)->admin()->create();
        $this->teacher = User::factory()->for($this->school)->teacher()->create();
        config(['cbt.school_code' => $this->school->code]);
        $this->bank = app(QuestionBankService::class);
        $this->credit = app(QuestionCreditService::class);
        $calendar = app(AcademicCalendarService::class);
        $catalog = app(MasterCatalogService::class);
        $year = $calendar->saveYear($this->school, [
            'starts_on' => '2026-07-01',
            'ends_on' => '2027-06-30',
        ]);
        $semester = $calendar->saveSemester($this->school, $year->id, [
            'number' => 1,
            'starts_on' => '2026-07-01',
            'ends_on' => '2026-12-31',
        ]);
        $calendar->activateYear($this->school, $year->id);
        $calendar->activateSemester($this->school, $year->id, $semester->id);
        $subject = $catalog->saveSubject($this->school, [
            'code' => 'BIN',
            'name' => 'Bahasa Indonesia',
            'is_active' => true,
        ]);
        $this->subjectId = $subject->id;
        $class = $catalog->saveSchoolClass($this->school, [
            'academic_year_id' => $year->id,
            'grade' => 10,
            'name' => 'A',
            'is_active' => true,
        ]);
        app(TeacherAssignmentService::class)->create($this->school, $this->teacher->id, [
            'subject_id' => $subject->id,
            'semester_id' => $semester->id,
            'school_class_id' => $class->id,
        ]);
    }

    private function draft(string $type = 'short_answer', ?User $actor = null): Question
    {
        return $this->bank->createDraft($actor ?? $this->admin, [
            'subject_id' => $this->subjectId,
            'type' => $type,
            'title' => 'Written Question Testing',
            'competency' => 'Materi Testing',
        ]);
    }

    private function payload(Question $q, array $extra = []): array
    {
        $base = ['version_id' => $q->latestVersion->id, 'prompt' => 'Pertanyaan pengujian.'];
        $data = $q->type->value === 'essay' ? [
            'guidance' => 'Pedoman jawaban pengujian.',
            'criteria' => [
                ['description' => 'Ketepatan konsep', 'max_points' => '20'],
                ['description' => 'Kelengkapan jawaban', 'max_points' => '30'],
                ['description' => 'Ketepatan contoh', 'max_points' => '30'],
            ],
        ] : [
            'case_sensitive' => '0',
            'alternatives' => [
                ['text' => 'Central Processing Unit', 'credit_percent' => '100'],
                ['text' => 'CPU', 'credit_percent' => '100'],
                ['text' => 'Central Processor Unit', 'credit_percent' => '50'],
            ],
        ];
        return array_replace($base, $data, $extra);
    }

    private function endpoint(Question $q, string $prefix = 'admin'): string
    {
        return route($prefix . '.questions.written.update', $q->id);
    }

    private function saved(Question $q, ?array $data = null, ?User $actor = null): QuestionVersion
    {
        $actor ??= $this->admin;
        $prefix = $actor->isTeacher() ? 'teacher' : 'admin';
        $this->actingAs($actor)->patch($this->endpoint($q, $prefix), $data ?? $this->payload($q))
            ->assertRedirect(route($prefix . '.questions.edit', $q->id))->assertSessionHasNoErrors();
        return $q->latestVersion()->firstOrFail();
    }

    private function snapshot(QuestionVersion $v): array
    {
        return [$v->fresh()->getRawOriginal(), $v->options()->get()->map(fn($o) => $o->getRawOriginal())->all()];
    }

    private function reject(Question $q, array $data, string|array $fields): void
    {
        $this->actingAs($this->admin)->patchJson($this->endpoint($q), $data)
            ->assertUnprocessable()->assertJsonValidationErrors($fields);
    }

    private function validationError(callable $callback, string $field): void
    {
        try {
            $callback();
            $this->fail('Invalid input accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    // 01
    public function test_short_answer_can_be_saved_and_reloaded(): void
    {
        $q = $this->draft();
        $v = $this->saved($q);
        $this->assertSame('Pertanyaan pengujian.', $v->prompt);
        $this->assertEquals(['schema_version' => 1, 'type' => 'short_answer', 'max_length' => 1000], $v->response_config);
        $this->assertSame('accepted_answers', $v->scoring_config['method']);
        $this->assertFalse($v->scoring_config['case_sensitive']);
        $this->assertCount(3, $v->scoring_config['accepted_answers']);
        $this->assertSame(100, $v->scoring_config['accepted_answers'][0]['credit_percent']);
        $this->assertSame(0, $v->options()->count());
        $this->assertTrue($v->isDraft());
        $this->get(route('admin.questions.edit', $q->id))->assertOk()->assertSee('Kunci Jawaban')
            ->assertViewHas('writtenData', fn($data) => $data['type'] === 'short_answer'
                && $data['case_sensitive'] === '0' && count($data['alternatives']) === 3);
    }

    // 02
    public function test_short_answer_credit_handles_normalization_and_partial_credit(): void
    {
        $v = $this->saved($this->draft());
        foreach ([
            ['Central Processing Unit', 1.0],
            ['central processing unit', 1.0],
            ['  CENTRAL   PROCESSING   UNIT  ', 1.0],
            ["Central\tProcessing\nUnit", 1.0],
            ['CPU', 1.0],
            ['cpu', 1.0],
            ['Central Processor Unit', 0.5],
            ['central processor unit', 0.5],
            ['Jawaban salah', 0.0],
            ['Central Processing Unit.', 0.0],
            ['', 0.0],
            ['   ', 0.0],
            [null, 0.0]
        ] as [$answer, $expected]) {
            $this->assertSame($expected, $this->credit->credit($v, $answer));
        }
    }

    // 03
    public function test_case_sensitive_matching_preserves_letter_case(): void
    {
        $q = $this->draft();
        $v = $this->saved($q, $this->payload($q, [
            'case_sensitive' => '1',
            'alternatives' => [
                ['text' => 'CPU', 'credit_percent' => '100'],
                ['text' => 'cpu', 'credit_percent' => '50'],
            ]
        ]));
        $this->assertTrue($v->scoring_config['case_sensitive']);
        foreach ([['CPU', 1.0], ['cpu', 0.5], ['Cpu', 0.0], [' CPU ', 1.0]] as [$answer, $expected]) {
            $this->assertSame($expected, $this->credit->credit($v, $answer));
        }
    }

    // 04
    public function test_short_answer_requires_at_least_one_full_credit_answer(): void
    {
        $q = $this->draft();
        $data = $this->payload($q);
        foreach ($data['alternatives'] as &$a)
            $a['credit_percent'] = '50';
        unset($a);
        $this->reject($q, $data, 'alternatives');
        $this->assertNull($q->latestVersion()->firstOrFail()->scoring_config);
    }

    // 05
    public function test_duplicate_normalized_alternatives_are_rejected(): void
    {
        $q = $this->draft();
        $data = $this->payload($q);
        $data['alternatives'][1]['text'] = ' CENTRAL   PROCESSING UNIT ';
        $this->reject($q, $data, 'alternatives.1.text');
    }

    // 06
    public function test_invalid_alternative_credit_percentages_are_rejected(): void
    {
        $q = $this->draft();
        foreach ([-1, 0, 101, 50.5, 'invalid'] as $percent) {
            $data = $this->payload($q);
            $data['alternatives'][1]['credit_percent'] = $percent;
            $this->reject($q, $data, 'alternatives.1.credit_percent');
        }
    }

    // 07
    public function test_invalid_alternative_lists_and_lengths_are_rejected(): void
    {
        $q = $this->draft();
        $this->reject($q, $this->payload($q, ['alternatives' => []]), 'alternatives');
        $data = $this->payload($q);
        unset($data['alternatives'][1]);
        $this->reject($q, $data, 'alternatives');
        $tooMany = array_map(fn($i) => ['text' => 'Answer ' . $i, 'credit_percent' => 100], range(1, 11));
        $this->reject($q, $this->payload($q, ['alternatives' => $tooMany]), 'alternatives');
        $data = $this->payload($q);
        $data['alternatives'][0]['text'] = str_repeat('A', 1001);
        $this->reject($q, $data, 'alternatives.0.text');
        $this->assertDatabaseCount('question_options', 0);
    }

    // 08
    public function test_essay_guidance_and_rubric_can_be_saved_and_reloaded(): void
    {
        $q = $this->draft('essay');
        $v = $this->saved($q);
        $this->assertEquals(['schema_version' => 1, 'type' => 'essay', 'max_length' => 20000], $v->response_config);
        $this->assertSame('manual_rubric', $v->scoring_config['method']);
        $this->assertSame('Pedoman jawaban pengujian.', $v->scoring_config['guidance']);
        $this->assertEquals([
            ['key' => 'criterion_01', 'description' => 'Ketepatan konsep', 'max_points' => 20],
            ['key' => 'criterion_02', 'description' => 'Kelengkapan jawaban', 'max_points' => 30],
            ['key' => 'criterion_03', 'description' => 'Ketepatan contoh', 'max_points' => 30],
        ], $v->scoring_config['criteria']);
        $this->assertSame(0, $v->options()->count());
        $this->assertArrayNotHasKey('scoring_config', $v->toArray());
        $this->assertArrayNotHasKey('response_config', $v->toArray());
        $this->get(route('admin.questions.edit', $q->id))->assertOk()->assertSee('Rubrik Penilaian')
            ->assertViewHas('writtenData', fn($data) => $data['type'] === 'essay'
                && count($data['criteria']) === 3 && $data['guidance'] === 'Pedoman jawaban pengujian.');
    }

    // 09
    public function test_ungraded_essay_returns_null_instead_of_zero(): void
    {
        $v = $this->saved($this->draft('essay'));
        foreach (['Jawaban uraian peserta.', '', '   ', null] as $answer) {
            $this->assertNull($this->credit->credit($v, $answer));
        }
    }

    // 10
    public function test_essay_credit_uses_total_rubric_points(): void
    {
        $v = $this->saved($this->draft('essay'));
        foreach ([[[15, 20, 25], 0.75], [[20, 30, 30], 1.0], [[0, 0, 0], 0.0]] as [$points, $expected]) {
            $this->assertSame($expected, $this->credit->gradeEssay($v, array_combine(
                ['criterion_01', 'criterion_02', 'criterion_03'],
                $points
            )));
        }
    }

    // 11
    public function test_essay_grading_requires_exactly_the_configured_criteria(): void
    {
        $v = $this->saved($this->draft('essay'));
        foreach ([
            [],
            ['criterion_01' => 10, 'criterion_02' => 10],
            ['criterion_01' => 10, 'criterion_02' => 10, 'criterion_99' => 10],
            ['criterion_01' => 10, 'criterion_02' => 10, 'criterion_03' => 10, 'criterion_04' => 10]
        ] as $points) {
            $this->validationError(fn() => $this->credit->gradeEssay($v, $points), 'points');
        }
    }

    // 12
    public function test_essay_grading_rejects_invalid_awarded_points(): void
    {
        $v = $this->saved($this->draft('essay'));
        foreach ([-1, 21, 10.5, '10', null] as $invalid) {
            $this->validationError(fn() => $this->credit->gradeEssay($v, [
                'criterion_01' => $invalid,
                'criterion_02' => 10,
                'criterion_03' => 10,
            ]), 'points.criterion_01');
        }
    }

    // 13
    public function test_duplicate_and_blank_rubric_criteria_are_rejected(): void
    {
        $q = $this->draft('essay');
        foreach ([' KETEPATAN   KONSEP ', ''] as $description) {
            $data = $this->payload($q);
            $data['criteria'][1]['description'] = $description;
            $this->reject($q, $data, 'criteria.1.description');
        }
    }

    // 14
    public function test_invalid_rubric_points_and_criterion_counts_are_rejected(): void
    {
        $q = $this->draft('essay');
        foreach ([0, -1, 101, 10.5] as $maximum) {
            $data = $this->payload($q);
            $data['criteria'][0]['max_points'] = $maximum;
            $this->reject($q, $data, 'criteria.0.max_points');
        }
        $this->reject($q, $this->payload($q, ['criteria' => []]), 'criteria');
        $tooMany = array_map(fn($i) => ['description' => 'Kriteria ' . $i, 'max_points' => 10], range(1, 11));
        $this->reject($q, $this->payload($q, ['criteria' => $tooMany]), 'criteria');
    }

    // 15
    public function test_protected_and_cross_type_fields_are_rejected(): void
    {
        $q = $this->draft();
        $protected = [
            'school_id' => 999,
            'subject_id' => 999,
            'created_by' => $this->teacher->id,
            'status' => 'published',
            'type' => 'essay',
            'scoring_config' => [],
            'response_config' => [],
            'version_number' => 99,
            'method' => 'manual_rubric',
            'options' => [],
            'guidance' => 'Unexpected',
            'criteria' => []
        ];
        $this->reject($q, $this->payload($q, $protected), array_keys($protected));
        $essay = $this->draft('essay');
        $this->reject($essay, $this->payload($essay, ['case_sensitive' => '0', 'alternatives' => []]), ['case_sensitive', 'alternatives']);
    }

    // 16
    public function test_objective_question_types_cannot_use_written_editor(): void
    {
        $this->actingAs($this->admin);
        foreach (['single_choice', 'multiple_choice', 'categorical', 'matching'] as $type) {
            $q = $this->draft($type);
            $this->patchJson($this->endpoint($q), $this->payload($q))->assertNotFound();
        }
        $this->assertDatabaseCount('question_options', 0);
    }

    // 17
    public function test_invalid_update_preserves_saved_content_and_valid_resave_keeps_version(): void
    {
        $q = $this->draft();
        $v = $this->saved($q);
        $before = $this->snapshot($v);
        $this->reject($q, $this->payload($q, [
            'prompt' => 'Invalid update',
            'alternatives' => [
                ['text' => 'Jawaban baru', 'credit_percent' => 50],
            ]
        ]), 'alternatives');
        $this->assertSame($before, $this->snapshot($v));
        $updated = $this->saved($q, $this->payload($q, [
            'prompt' => 'Pertanyaan yang diperbarui.',
            'alternatives' => [
                ['text' => 'Jawaban baru', 'credit_percent' => 100],
            ]
        ]));
        $this->assertEquals($v->id, $updated->id);
        $this->assertSame('Pertanyaan yang diperbarui.', $updated->prompt);
        $this->assertCount(1, $updated->scoring_config['accepted_answers']);
        $this->assertSame(1, $q->versions()->count());
        $this->assertDatabaseCount('question_options', 0);
    }

    // 18
    public function test_published_written_versions_cannot_be_edited(): void
    {
        foreach (['short_answer', 'essay'] as $type) {
            $q = $this->draft($type);
            $v = $this->saved($q);
            DB::table('question_versions')->where('id', $v->id)->update(['status' => 'published', 'published_at' => now()]);
            $before = $this->snapshot($v);
            $this->reject($q, $this->payload($q, ['prompt' => 'Unauthorized update.']), 'question');
            $this->assertSame($before, $this->snapshot($v));
            $this->get(route('admin.questions.edit', $q->id))->assertOk()->assertDontSee('Simpan Isi Soal');
        }
    }

    // 19
    public function test_stale_version_id_cannot_overwrite_a_newer_draft(): void
    {
        $q = $this->draft('essay');
        $v = $this->saved($q);
        DB::table('question_versions')->where('id', $v->id)->update(['status' => 'published', 'published_at' => now()]);
        $before = $this->snapshot($v);
        $id = DB::table('question_versions')->insertGetId([
            'school_id' => $q->school_id,
            'subject_id' => $q->subject_id,
            'question_id' => $q->id,
            'created_by' => $q->created_by,
            'version_number' => 2,
            'status' => 'draft',
            'title' => 'New Written Draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->reject($q, $this->payload($q, ['version_id' => $v->id]), 'version_id');
        $this->assertSame($before, $this->snapshot($v));
        $this->assertNull(QuestionVersion::findOrFail($id)->scoring_config);
        $this->assertDatabaseCount('question_versions', 2);
    }

    // 20
    public function test_teacher_can_edit_own_assigned_written_questions(): void
    {
        foreach (['short_answer', 'essay'] as $type) {
            $q = $this->draft($type, $this->teacher);
            $v = $this->saved($q, actor: $this->teacher);
            $this->assertNotNull($v->scoring_config);
            $this->get(route('teacher.questions.edit', $q->id))->assertOk()->assertSee('Simpan Isi Soal');
        }
    }

    // 21
    public function test_teacher_cannot_edit_other_questions_or_edit_after_assignment_revocation(): void
    {
        $adminQuestion = $this->draft();
        $teacherQuestion = $this->draft('essay', $this->teacher);
        $this->actingAs($this->teacher)->patchJson($this->endpoint($adminQuestion, 'teacher'), $this->payload($adminQuestion))->assertNotFound();
        $assignment = $this->teacher->teachingAssignments()->firstOrFail();
        app(TeacherAssignmentService::class)->setStatus($this->school, $this->teacher->id, $assignment->id, false);
        $this->patchJson($this->endpoint($teacherQuestion, 'teacher'), $this->payload($teacherQuestion))->assertNotFound();
        $this->assertNull($teacherQuestion->latestVersion()->firstOrFail()->scoring_config);
    }

    // 22
    public function test_admin_cannot_edit_written_question_from_another_school(): void
    {
        $school = School::factory()->create();
        $admin = User::factory()->for($school)->admin()->create();
        $subject = app(MasterCatalogService::class)->saveSubject($school, [
            'code' => 'BIN',
            'name' => 'Bahasa Indonesia',
            'is_active' => true,
        ]);
        $q = $this->bank->createDraft($admin, ['subject_id' => $subject->id, 'type' => 'essay', 'title' => 'Foreign Written Question']);
        $this->actingAs($this->admin)->patchJson($this->endpoint($q), $this->payload($q))->assertNotFound();
        $this->assertNull($q->latestVersion()->firstOrFail()->scoring_config);
    }

    // 23
    public function test_students_cannot_access_written_editor_routes(): void
    {
        $q = $this->draft();
        $student = User::factory()->for($this->school)->student()->create();
        $this->actingAs($student);
        foreach (['admin', 'teacher'] as $prefix) {
            $this->patchJson($this->endpoint($q, $prefix), $this->payload($q))->assertForbidden();
        }
        $this->assertNull($q->latestVersion()->firstOrFail()->scoring_config);
    }

    // 24
    public function test_unified_credit_service_delegates_all_four_objective_types(): void
    {
        $this->actingAs($this->admin);
        $scenarios = [
            'single_choice' => [
                'items' => [
                    ['content' => 'A', 'correct' => '1'],
                    ['content' => 'B', 'correct' => '0'],
                ],
                'answer' => ['item_01']
            ],
            'multiple_choice' => [
                'items' => [
                    ['content' => 'A', 'correct' => '1'],
                    ['content' => 'B', 'correct' => '1'],
                    ['content' => 'C', 'correct' => '0'],
                ],
                'answer' => ['item_01', 'item_02']
            ],
            'categorical' => [
                'items' => [
                    ['content' => 'A', 'target' => '0'],
                    ['content' => 'B', 'target' => '1'],
                ],
                'targets' => ['Benar', 'Salah'],
                'answer' => ['item_01' => 'target_01', 'item_02' => 'target_02']
            ],
            'matching' => [
                'items' => [
                    ['content' => 'A', 'target' => '0'],
                    ['content' => 'B', 'target' => '1'],
                ],
                'targets' => ['X', 'Y'],
                'answer' => ['item_01' => 'target_01', 'item_02' => 'target_02']
            ],
        ];
        foreach ($scenarios as $type => $scenario) {
            $q = $this->draft($type);
            $answer = $scenario['answer'];
            unset($scenario['answer']);
            $data = ['version_id' => $q->latestVersion->id, 'prompt' => 'Objective integration test.', 'method' => 'all_or_nothing'] + $scenario;
            $this->patch(route('admin.questions.objective.update', $q->id), $data)->assertSessionHasNoErrors();
            $v = $q->latestVersion()->firstOrFail();
            $this->assertSame(1.0, $this->credit->credit($v, $answer));
            $this->assertSame(0.0, $this->credit->credit($v, null));
        }
    }

    // 25
    public function test_credit_service_rejects_invalid_answers_and_inconsistent_configuration(): void
    {
        $short = $this->saved($this->draft());
        $essay = $this->saved($this->draft('essay'));
        foreach ([
            [$short, ['invalid']],
            [$short, str_repeat('A', 1001)],
            [$essay, ['invalid']],
            [$essay, str_repeat('A', 20001)]
        ] as [$v, $answer]) {
            $this->validationError(fn() => $this->credit->credit($v, $answer), 'answer');
        }
        $config = $short->scoring_config;
        $config['accepted_answers'] = [['text' => 'Partial answer only', 'credit_percent' => 50]];
        $short->scoring_config = $config;
        $this->expectException(LogicException::class);
        $this->credit->credit($short, 'Partial answer only');
    }
}