<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\School;
use App\Models\User;
use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use App\Services\Questions\ObjectiveCreditService;
use App\Services\Questions\QuestionBankService;
use App\Services\Teachers\TeacherAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Tests\TestCase;

class ObjectiveQuestionEditorTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $admin;
    private User $teacher;
    private int $subjectId;

    private QuestionBankService $bank;
    private ObjectiveCreditService $credit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(
            \App\Http\Middleware\RequireQuestionRevision::class,
            \Tests\Support\LegacyQuestionRevisionMiddleware::class
        );

        $this->withoutVite();

        $this->school = School::factory()->create();

        $this->admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        $this->teacher = User::factory()
            ->for($this->school)
            ->teacher()
            ->create();

        config([
            'cbt.school_code' => $this->school->code,
        ]);

        $this->bank = app(QuestionBankService::class);
        $this->credit = app(ObjectiveCreditService::class);

        $calendar = app(AcademicCalendarService::class);
        $catalog = app(MasterCatalogService::class);

        $year = $calendar->saveYear(
            $this->school,
            [
                'starts_on' => '2026-07-01',
                'ends_on' => '2027-06-30',
            ]
        );

        $semester = $calendar->saveSemester(
            $this->school,
            $year->id,
            [
                'number' => 1,
                'starts_on' => '2026-07-01',
                'ends_on' => '2026-12-31',
            ]
        );

        $calendar->activateYear(
            $this->school,
            $year->id
        );

        $calendar->activateSemester(
            $this->school,
            $year->id,
            $semester->id
        );

        $subject = $catalog->saveSubject(
            $this->school,
            [
                'code' => 'MTK',
                'name' => 'Matematika',
                'is_active' => true,
            ]
        );

        $this->subjectId = $subject->id;

        $class = $catalog->saveSchoolClass(
            $this->school,
            [
                'academic_year_id' => $year->id,
                'grade' => 10,
                'name' => 'A',
                'is_active' => true,
            ]
        );

        app(TeacherAssignmentService::class)->create(
            $this->school,
            $this->teacher->id,
            [
                'subject_id' => $subject->id,
                'semester_id' => $semester->id,
                'school_class_id' => $class->id,
            ]
        );
    }

    private function draft(
        string $type = 'single_choice',
        ?User $actor = null
    ): Question {
        return $this->bank->createDraft(
            $actor ?? $this->admin,
            [
                'subject_id' => $this->subjectId,
                'type' => $type,
                'title' => 'Soal Objective Testing',
                'competency' => 'Materi Testing',
            ]
        );
    }

    private function payload(
        Question $q,
        string $method = 'all_or_nothing'
    ): array {
        $data = [
            'version_id' => $q->latestVersion->id,
            'prompt' => 'Pertanyaan pengujian.',
            'method' => $method,
        ];

        return match ($q->type->value) {

            'multiple_choice' => $data + [
                'items' => [
                    ['content' => 'A', 'correct' => '1'],
                    ['content' => 'B', 'correct' => '1'],
                    ['content' => 'C', 'correct' => '0'],
                    ['content' => 'D', 'correct' => '0'],
                ],
            ],

            'categorical' => $data + [
                'items' => [
                    [
                        'content' => 'Pernyataan A',
                        'target' => '0',
                    ],
                    [
                        'content' => 'Pernyataan B',
                        'target' => '1',
                    ],
                    [
                        'content' => 'Pernyataan C',
                        'target' => '0',
                    ],
                    [
                        'content' => 'Pernyataan D',
                        'target' => '1',
                    ],
                ],
                'targets' => ['Benar', 'Salah'],
            ],

            'matching' => $data + [
                'items' => [
                    ['content' => 'CPU', 'target' => '0'],
                    ['content' => 'RAM', 'target' => '1'],
                ],
                'targets' => [
                    'Proses',
                    'Memori',
                    'Pengecoh',
                ],
            ],

            default => $data + [
                'items' => [
                    ['content' => 'A', 'correct' => '1'],
                    ['content' => 'B', 'correct' => '0'],
                    ['content' => 'C', 'correct' => '0'],
                ],
            ],
        };
    }

    private function endpoint(
        Question $q,
        string $prefix = 'admin'
    ): string {
        return route(
            $prefix . '.questions.objective.update',
            $q->id
        );
    }

    private function saved(
        Question $q,
        ?array $data = null,
        ?User $actor = null
    ): QuestionVersion {
        $actor ??= $this->admin;

        $prefix = $actor->isTeacher()
            ? 'teacher'
            : 'admin';

        $this->actingAs($actor)
            ->patch(
                $this->endpoint($q, $prefix),
                $data ?? $this->payload($q)
            )
            ->assertRedirect(
                route($prefix . '.questions.edit', $q->id)
            )
            ->assertSessionHasNoErrors();

        return $q->latestVersion()->firstOrFail();
    }

    private function snapshot(
        QuestionVersion $v
    ): array {
        return [
            $v->fresh()->getRawOriginal(),

            $v->options()
                ->get()
                ->map(fn($o) => $o->getRawOriginal())
                ->all(),
        ];
    }

    // 01
    public function test_single_choice_save_and_editor_reload(): void
    {
        $q = $this->draft();
        $v = $this->saved($q);

        $this->assertSame(
            'Pertanyaan pengujian.',
            $v->prompt
        );

        $this->assertSame(
            ['item_01'],
            $v->scoring_config['correct_option_keys']
        );

        $this->assertSame(
            ['item_01', 'item_02', 'item_03'],
            $v->response_config['item_keys']
        );

        $this->assertSame(
            [],
            $v->response_config['target_keys']
        );

        $this->assertSame(
            ['choice', 'choice', 'choice'],
            $v->options()->pluck('group_key')->all()
        );

        $this->assertSame(
            1.0,
            $this->credit->credit($v, ['item_01'])
        );

        $this->assertSame(
            0.0,
            $this->credit->credit($v, ['item_02'])
        );

        $this->assertSame(
            0.0,
            $this->credit->credit($v, [])
        );

        $this->get(
            route('admin.questions.edit', $q->id)
        )
            ->assertOk()
            ->assertViewHas(
                'objectiveData',
                fn($data) =>
                    $data['items'][0]['correct'] === true
                    && $data['items'][1]['correct'] === false
            );

        $this->assertTrue($v->isDraft());

        $this->assertSame(
            1,
            $q->versions()->count()
        );
    }

    // 02
    public function test_multiple_choice_proportional_credit(): void
    {
        $q = $this->draft('multiple_choice');

        $v = $this->saved(
            $q,
            $this->payload($q, 'proportional')
        );

        $this->assertSame(
            ['item_01', 'item_02'],
            $v->scoring_config['correct_option_keys']
        );

        foreach ([
            [['item_01', 'item_02'], 1.0],
            [['item_01'], 0.5],
            [['item_01', 'item_03'], 0.0],
            [['item_01', 'item_02', 'item_03'], 0.5],
            [['item_03', 'item_04'], 0.0],
            [['item_01', 'item_02', 'item_03', 'item_04'], 0.0],
            [[], 0.0],
        ] as [$answer, $expected]) {

            $this->assertSame(
                $expected,
                $this->credit->credit($v, $answer)
            );
        }
    }

    // 03
    public function test_categorical_save_and_credit(): void
    {
        $q = $this->draft('categorical');

        $v = $this->saved(
            $q,
            $this->payload($q, 'proportional')
        );

        $pairs = [
            'item_01' => 'target_01',
            'item_02' => 'target_02',
            'item_03' => 'target_01',
            'item_04' => 'target_02',
        ];

        $this->assertSame(
            $pairs,
            $v->scoring_config['correct_pairs']
        );

        $this->assertSame(
            6,
            $v->options()->count()
        );

        $this->assertSame(
            1.0,
            $this->credit->credit($v, $pairs)
        );

        $this->assertSame(
            0.5,
            $this->credit->credit(
                $v,
                array_slice($pairs, 0, 2, true)
            )
        );

        $this->assertSame(
            0.0,
            $this->credit->credit($v, [])
        );

        $this->get(
            route('admin.questions.edit', $q->id)
        )
            ->assertOk()
            ->assertViewHas(
                'objectiveData',
                fn($data) =>
                    $data['targets'] === ['Benar', 'Salah']
                    && $data['items'][1]['target'] === '1'
            );
    }

    // 04
    public function test_matching_save_and_credit_with_distractor(): void
    {
        $q = $this->draft('matching');

        $v = $this->saved(
            $q,
            $this->payload($q, 'proportional')
        );

        $this->assertSame(
            ['item', 'item', 'target', 'target', 'target'],
            $v->options()->pluck('group_key')->all()
        );

        $this->assertSame(
            ['target_01', 'target_02', 'target_03'],
            $v->response_config['target_keys']
        );

        $this->assertSame(
            1.0,
            $this->credit->credit($v, [
                'item_01' => 'target_01',
                'item_02' => 'target_02',
            ])
        );

        $this->assertSame(
            0.5,
            $this->credit->credit($v, [
                'item_01' => 'target_01',
                'item_02' => 'target_03',
            ])
        );

        $this->assertSame(
            0.0,
            $this->credit->credit($v, [])
        );
    }

    // 05
    public function test_all_or_nothing_and_half_credit(): void
    {
        $q = $this->draft('categorical');

        $full = [
            'item_01' => 'target_01',
            'item_02' => 'target_02',
            'item_03' => 'target_01',
            'item_04' => 'target_02',
        ];

        foreach ([
            'all_or_nothing' => 0.0,
            'half_credit' => 0.5,
        ] as $method => $partial) {

            $v = $this->saved(
                $q,
                $this->payload($q, $method)
            );

            $this->assertSame(
                1.0,
                $this->credit->credit($v, $full)
            );

            $this->assertSame(
                $partial,
                $this->credit->credit(
                    $v,
                    array_slice($full, 0, 2, true)
                )
            );

            $this->assertSame(
                $partial,
                $this->credit->credit(
                    $v,
                    array_slice($full, 0, 3, true)
                )
            );

            $this->assertSame(
                0.0,
                $this->credit->credit(
                    $v,
                    array_slice($full, 0, 1, true)
                )
            );
        }
    }

    // 06
    public function test_resaving_replaces_options_and_keeps_version(): void
    {
        $q = $this->draft();

        $old = $this->saved($q);

        $data = $this->payload($q);

        $data['items'] = [
            ['content' => 'X', 'correct' => '0'],
            ['content' => 'Y', 'correct' => '1'],
        ];

        $new = $this->saved($q, $data);

        $this->assertSame(
            $old->id,
            $new->id
        );

        $this->assertSame(
            ['X', 'Y'],
            $new->options()->pluck('content')->all()
        );

        $this->assertSame(
            ['item_02'],
            $new->scoring_config['correct_option_keys']
        );

        $this->assertDatabaseCount('question_options', 2);
        $this->assertDatabaseCount('question_versions', 1);
    }

    // 07
    public function test_single_choice_requires_exactly_one_correct_answer(): void
    {
        $q = $this->draft();

        foreach ([
            ['0', '0', '0'],
            ['1', '1', '0'],
        ] as $flags) {

            $data = $this->payload($q);

            foreach ($flags as $i => $flag) {
                $data['items'][$i]['correct'] = $flag;
            }

            $this->actingAs($this->admin)
                ->patchJson(
                    $this->endpoint($q),
                    $data
                )
                ->assertUnprocessable()
                ->assertJsonValidationErrors('items');
        }

        $this->assertDatabaseCount('question_options', 0);
    }

    // 08
    public function test_multiple_choice_rejects_all_correct_and_all_wrong(): void
    {
        $q = $this->draft('multiple_choice');

        foreach (['0', '1'] as $flag) {

            $data = $this->payload($q);

            foreach ($data['items'] as &$item) {
                $item['correct'] = $flag;
            }

            unset($item);

            $this->actingAs($this->admin)
                ->patchJson(
                    $this->endpoint($q),
                    $data
                )
                ->assertUnprocessable()
                ->assertJsonValidationErrors('items');
        }
    }

    // 09
    public function test_duplicate_and_blank_item_content_are_rejected(): void
    {
        $q = $this->draft();

        foreach ([' a ', ''] as $content) {

            $data = $this->payload($q);

            $data['items'][1]['content'] = $content;

            $this->actingAs($this->admin)
                ->patchJson(
                    $this->endpoint($q),
                    $data
                )
                ->assertUnprocessable()
                ->assertJsonValidationErrors(
                    'items.1.content'
                );
        }
    }

    // 10
    public function test_invalid_method_and_non_list_items_are_rejected(): void
    {
        $q = $this->draft();

        $this->actingAs($this->admin);

        foreach ([
            'invalid_method',
            'proportional',
            'half_credit',
        ] as $method) {

            $this->patchJson(
                $this->endpoint($q),
                $this->payload($q, $method)
            )
                ->assertUnprocessable()
                ->assertJsonValidationErrors('method');
        }

        $data = $this->payload($q);

        unset($data['items'][1]);

        $this->patchJson(
            $this->endpoint($q),
            $data
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
    }

    // 11
    public function test_categorical_rejects_invalid_target_and_duplicate_categories(): void
    {
        $q = $this->draft('categorical');

        $data = $this->payload($q);

        $data['items'][0]['target'] = '2';

        $this->actingAs($this->admin)
            ->patchJson(
                $this->endpoint($q),
                $data
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                'items.0.target'
            );

        $data = $this->payload($q);

        $data['targets'][1] = ' benar ';

        $this->patchJson(
            $this->endpoint($q),
            $data
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('targets.1');
    }

    // 12
    public function test_matching_rejects_duplicate_pairs(): void
    {
        $q = $this->draft('matching');

        $data = $this->payload($q);

        $data['items'][1]['target'] = '0';

        $this->actingAs($this->admin)
            ->patchJson(
                $this->endpoint($q),
                $data
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                'items.1.target'
            );
    }

    // 13
    public function test_protected_fields_cannot_be_submitted(): void
    {
        $q = $this->draft();

        $extra = [
            'school_id' => 999,
            'status' => 'published',
            'scoring_config' => [],
            'response_config' => [],
            'type' => 'essay',
            'title' => 'Unauthorized',
        ];

        $this->actingAs($this->admin)
            ->patchJson(
                $this->endpoint($q),
                $this->payload($q) + $extra
            )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                array_keys($extra)
            );

        $this->assertDatabaseCount('question_options', 0);
    }

    // 14
    public function test_invalid_update_preserves_existing_content(): void
    {
        $q = $this->draft();
        $v = $this->saved($q);

        $before = $this->snapshot($v);

        $data = $this->payload($q);

        $data['prompt'] = 'Should not be saved';

        $data['items'][1]['content'] = 'A';

        $this->patchJson(
            $this->endpoint($q),
            $data
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors(
                'items.1.content'
            );

        $this->assertSame(
            $before,
            $this->snapshot($v)
        );
    }

    // 15
    public function test_published_version_cannot_be_edited(): void
    {
        $q = $this->draft();
        $v = $this->saved($q);

        // Test-only published fixture.
        DB::table('question_versions')
            ->where('id', $v->id)
            ->update([
                'status' => 'published',
                'published_at' => now(),
            ]);

        $before = $this->snapshot($v);

        $this->patchJson(
            $this->endpoint($q),
            $this->payload($q)
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('question');

        $this->assertSame(
            $before,
            $this->snapshot($v)
        );
    }

    // 16
    public function test_stale_version_id_cannot_overwrite_new_draft(): void
    {
        $q = $this->draft();
        $v = $this->saved($q);

        DB::table('question_versions')
            ->where('id', $v->id)
            ->update([
                'status' => 'published',
                'published_at' => now(),
            ]);

        $before = $this->snapshot($v);

        // Test-only version fixture.
        $id = DB::table('question_versions')
            ->insertGetId([
                'school_id' => $q->school_id,
                'subject_id' => $q->subject_id,
                'question_id' => $q->id,
                'created_by' => $q->created_by,
                'version_number' => 2,
                'status' => 'draft',
                'title' => 'New Draft',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

        $this->patchJson(
            $this->endpoint($q),
            $this->payload($q)
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('version_id');

        $this->assertSame(
            $before,
            $this->snapshot($v)
        );

        $this->assertNull(
            QuestionVersion::findOrFail($id)->prompt
        );
    }

    // 17
    public function test_teacher_can_save_own_assigned_question(): void
    {
        $q = $this->draft(
            'single_choice',
            $this->teacher
        );

        $v = $this->saved(
            $q,
            actor: $this->teacher
        );

        $this->assertSame(
            ['item_01'],
            $v->scoring_config['correct_option_keys']
        );

        $this->get(
            route('teacher.questions.edit', $q->id)
        )->assertOk();
    }

    // 18
    public function test_teacher_cannot_edit_admin_question(): void
    {
        $q = $this->draft();

        $this->actingAs($this->teacher)
            ->patchJson(
                $this->endpoint($q, 'teacher'),
                $this->payload($q)
            )
            ->assertNotFound();

        $this->assertDatabaseCount('question_options', 0);
    }

    // 19
    public function test_revoked_teacher_assignment_blocks_editor(): void
    {
        $q = $this->draft(
            'single_choice',
            $this->teacher
        );

        $assignment = $this->teacher
            ->teachingAssignments()
            ->firstOrFail();

        app(TeacherAssignmentService::class)->setStatus(
            $this->school,
            $this->teacher->id,
            $assignment->id,
            false
        );

        $this->actingAs($this->teacher)
            ->patchJson(
                $this->endpoint($q, 'teacher'),
                $this->payload($q)
            )
            ->assertNotFound();

        $this->assertDatabaseCount('question_options', 0);
    }

    // 20
    public function test_admin_cannot_edit_foreign_school_question(): void
    {
        $other = School::factory()->create();

        $otherAdmin = User::factory()
            ->for($other)
            ->admin()
            ->create();

        $subject = app(MasterCatalogService::class)
            ->saveSubject(
                $other,
                [
                    'code' => 'MTK',
                    'name' => 'Matematika',
                    'is_active' => true,
                ]
            );

        $q = $this->bank->createDraft(
            $otherAdmin,
            [
                'subject_id' => $subject->id,
                'type' => 'single_choice',
                'title' => 'Foreign Question',
            ]
        );

        $this->actingAs($this->admin)
            ->patchJson(
                $this->endpoint($q),
                $this->payload($q)
            )
            ->assertNotFound();

        $this->assertDatabaseCount('question_options', 0);
    }

    // 21
    public function test_student_cannot_access_objective_routes(): void
    {
        $q = $this->draft();

        $student = User::factory()
            ->for($this->school)
            ->student()
            ->create();

        $this->actingAs($student);

        foreach (['admin', 'teacher'] as $prefix) {

            $this->patchJson(
                $this->endpoint($q, $prefix),
                $this->payload($q)
            )
                ->assertForbidden();
        }

        $this->assertDatabaseCount('question_options', 0);
    }

    // 22
    public function test_nonobjective_types_are_rejected(): void
    {
        $this->actingAs($this->admin);

        foreach (['short_answer', 'essay'] as $type) {

            $q = $this->draft($type);

            $this->patchJson(
                $this->endpoint($q),
                $this->payload($q)
            )
                ->assertNotFound();
        }

        $this->assertDatabaseCount('question_options', 0);
    }

    // 23
    public function test_credit_service_rejects_invalid_answer_structures(): void
    {
        $v = $this->saved(
            $this->draft()
        );

        $matching = $this->saved(
            $this->draft('matching')
        );

        foreach ([
            [$v, ['unknown']],
            [$v, ['item_01', 'item_01']],
            [$v, ['item_01', 'item_02']],
            [$v, ['key' => 'item_01']],

            [
                $matching,
                [
                    'item_01' => 'target_01',
                    'item_02' => 'target_01',
                ],
            ],

            [
                $matching,
                ['item_01' => 'unknown'],
            ],
        ] as [$version, $answer]) {

            try {
                $this->credit->credit(
                    $version,
                    $answer
                );

                $this->fail(
                    'Invalid answer accepted.'
                );
            } catch (ValidationException $e) {
                $this->assertArrayHasKey(
                    'answer',
                    $e->errors()
                );
            }
        }
    }

    // 24
    public function test_credit_service_rejects_inconsistent_configuration(): void
    {
        $v = $this->saved(
            $this->draft()
        );

        $config = $v->response_config;

        $config['item_keys'][] = 'item_99';

        $v->response_config = $config;

        $this->expectException(LogicException::class);

        $this->credit->credit(
            $v,
            ['item_01']
        );
    }

    // 25
    public function test_draft_transaction_rolls_back_after_mutation_failure(): void
    {
        $q = $this->draft();
        $v = $this->saved($q);

        $before = $this->snapshot($v);

        try {
            $this->bank->mutateDraft(
                $this->admin,
                $q->id,
                $v->id,
                function (Question $question, QuestionVersion $version) {
                    $version->options()->delete();

                    $version->prompt = 'Rollback probe';

                    $version->save();

                    throw new RuntimeException(
                        'Rollback probe'
                    );
                }
            );

            $this->fail(
                'Expected mutation failure.'
            );
        } catch (RuntimeException $e) {
            $this->assertSame(
                'Rollback probe',
                $e->getMessage()
            );
        }

        $this->assertSame(
            $before,
            $this->snapshot($v)
        );
    }
}