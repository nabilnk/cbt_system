<?php

namespace Tests\Feature;

use App\Models\Question;
use App\Models\QuestionMedia;
use App\Models\QuestionVersion;
use App\Models\School;
use App\Models\User;
use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use App\Services\Questions\QuestionBankService;
use App\Services\Questions\QuestionCreditService;
use App\Services\Questions\RichDocumentService;
use App\Services\Questions\RichQuestionService;
use App\Services\Teachers\TeacherAssignmentService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RichQuestionMediaTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $admin;
    private User $teacher;
    private int $subjectId;
    private QuestionBankService $bank;
    private RichQuestionService $rich;
    private RichDocumentService $documents;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(
            \App\Http\Middleware\RequireQuestionRevision::class,
            \Tests\Support\LegacyQuestionRevisionMiddleware::class
        );
        $this->withoutVite();
        Storage::fake('question_media');
        $this->school = School::factory()->create();
        $this->admin = User::factory()->for($this->school)->admin()->create();
        $this->teacher = User::factory()->for($this->school)->teacher()->create();
        config(['cbt.school_code' => $this->school->code]);
        $this->bank = app(QuestionBankService::class);
        $this->rich = app(RichQuestionService::class);
        $this->documents = app(RichDocumentService::class);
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
            'code' => 'MTK',
            'name' => 'Matematika',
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

    private function routeFor(Question $q, string $action, string $prefix = 'admin', array $extra = []): string
    {
        return route($prefix . '.questions.' . $action, ['question' => $q->id] + $extra);
    }

    private function version(Question $q): QuestionVersion
    {
        return $q->latestVersion()->firstOrFail();
    }

    private function draft(string $type = 'single_choice', ?User $actor = null, ?int $subjectId = null): Question
    {
        return $this->bank->createDraft($actor ?? $this->admin, [
            'subject_id' => $subjectId ?? $this->subjectId,
            'type' => $type,
            'title' => 'Rich Question Testing',
        ]);
    }

    private function basicPayload(Question $q, string $prompt = 'Pertanyaan awal.'): array
    {
        $base = ['version_id' => $this->version($q)->id, 'prompt' => $prompt];
        return match ($q->type->value) {
            'single_choice' => $base + [
                'method' => 'all_or_nothing',
                'items' => [
                    ['content' => 'Jawaban A', 'correct' => '1'],
                    ['content' => 'Jawaban B', 'correct' => '0'],
                ]
            ],
            'multiple_choice' => $base + [
                'method' => 'proportional',
                'items' => [
                    ['content' => 'A', 'correct' => '1'],
                    ['content' => 'B', 'correct' => '1'],
                    ['content' => 'C', 'correct' => '0'],
                ]
            ],
            'categorical', 'matching' => $base + [
                'method' => 'proportional',
                'items' => [
                    ['content' => 'Item A', 'target' => '0'],
                    ['content' => 'Item B', 'target' => '1'],
                ],
                'targets' => ['Target A', 'Target B']
            ],
            'short_answer' => $base + [
                'case_sensitive' => '0',
                'alternatives' => [
                    ['text' => 'empat', 'credit_percent' => '100'],
                ]
            ],
            'essay' => $base + [
                'guidance' => 'Pedoman rahasia',
                'criteria' => [
                    ['description' => 'Konsep', 'max_points' => '20'],
                ]
            ],
        };
    }

    private function readyQuestion(string $type = 'single_choice', ?User $actor = null, ?int $subjectId = null): Question
    {
        $actor ??= $this->admin;
        $q = $this->draft($type, $actor, $subjectId);
        $action = $q->type->usesOptions() ? 'objective.update' : 'written.update';
        $prefix = $actor->isTeacher() ? 'teacher' : 'admin';
        $this->actingAs($actor)->patch($this->routeFor($q, $action, $prefix), $this->basicPayload($q))
            ->assertSessionHasNoErrors();
        return $q;
    }

    private function payload(Question $q, string $source, string $field = 'prompt'): array
    {
        $v = $this->version($q);
        $fields = RichQuestionService::fields($v);
        return [
            'version_id' => $v->id,
            'field' => $field,
            'fingerprint' => $this->rich->fingerprint($v, $field, $fields[$field] ?? ''),
            'source' => $source
        ];
    }

    private function saveRich(Question $q, string $source, string $field = 'prompt', string $prefix = 'admin'): void
    {
        $this->patch($this->routeFor($q, 'rich.update', $prefix), $this->payload($q, $source, $field))
            ->assertRedirect($this->routeFor($q, 'rich.edit', $prefix, ['field' => $field]))
            ->assertSessionHasNoErrors();
    }

    private function upload(Question $q, string $prefix = 'admin'): QuestionMedia
    {
        $this->post($this->routeFor($q, 'media.store', $prefix), [
            'version_id' => $this->version($q)->id,
            'image' => UploadedFile::fake()->image('figure.png', 100, 80),
        ])->assertSessionHasNoErrors();
        return QuestionMedia::query()->where('origin_question_id', $q->id)->latest('id')->firstOrFail();
    }

    private function stimulus(Question $q, string $source = 'Bacalah **teks** berikut.', string $prefix = 'admin'): int
    {
        $this->post($this->routeFor($q, 'stimuli.store', $prefix), [
            'version_id' => $this->version($q)->id,
            'title' => 'Materi bersama',
            'source' => $source,
        ])->assertSessionHasNoErrors();
        return (int) $this->version($q)->stimulus_id;
    }

    // 01
    public function test_rich_page_requires_saved_basic_content(): void
    {
        $q = $this->draft();
        $this->actingAs($this->admin)->get($this->routeFor($q, 'rich.edit'))
            ->assertOk()->assertSee('Simpan isi soal dan pengaturan jawaban terlebih dahulu.');
        $this->patchJson($this->routeFor($q, 'rich.update'), $this->payload($q, 'Isi'))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
    }

    // 02
    public function test_markup_renders_format_lists_tables_and_formula_without_html_input(): void
    {
        $source = "**Tebal** dan *miring* serta __bawah__\n- A\n- B\n1. Satu\n2. Dua\n| X | Y |\n| 1 | 2 |\n::math x^2";
        $html = $this->documents->render($source, fn($id) => '/unused')->toHtml();
        foreach (['<strong>Tebal</strong>', '<em>miring</em>', '<u>bawah</u>', '<ul ', '<ol ', '<table ', '<th>X</th>', '<td>2</td>', 'data-cbt-math>x^2'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertStringContainsString('Tebal dan miring serta bawah', $this->documents->parse($source)['plain']);
    }

    // 03
    public function test_raw_html_and_external_urls_are_literal_not_executable(): void
    {
        $source = '<script>alert(1)</script> <img src="https://evil.example/x" onerror="alert(1)"> [click](javascript:alert(1))';
        $html = $this->documents->render($source, fn($id) => '/unused')->toHtml();
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    // 04
    public function test_rich_prompt_persists_and_does_not_change_scoring(): void
    {
        $q = $this->readyQuestion();
        $before = $this->version($q)->scoring_config;
        $this->saveRich($q, 'Hitung **dua tambah dua**.');
        $v = $this->version($q);
        $this->assertSame('Hitung dua tambah dua.', $v->prompt);
        $this->assertEquals($before, $v->scoring_config);
        $this->assertSame(1.0, app(QuestionCreditService::class)->credit($v, ['item_01']));
        $this->get($this->routeFor($q, 'rich.edit'))->assertOk()
            ->assertSee('<strong>dua tambah dua</strong>', false);
        $this->assertArrayNotHasKey('rich_content', $v->toArray());
    }

    // 05
    public function test_option_rich_content_preserves_option_keys_and_correct_answer(): void
    {
        $q = $this->readyQuestion();
        $this->saveRich($q, '**Empat**', 'item_01');
        $v = $this->version($q);
        $this->assertSame(['item_01', 'item_02'], $v->options()->pluck('option_key')->all());
        $this->assertSame('Empat', $v->options()->where('option_key', 'item_01')->firstOrFail()->content);
        $this->assertSame(['item_01'], $v->scoring_config['correct_option_keys']);
        $this->assertSame(1.0, app(QuestionCreditService::class)->credit($v, ['item_01']));
    }

    // 06
    public function test_duplicate_option_projection_is_rejected(): void
    {
        $q = $this->readyQuestion();
        $this->patchJson($this->routeFor($q, 'rich.update'), $this->payload($q, '**Jawaban B**', 'item_01'))
            ->assertUnprocessable()->assertJsonValidationErrors('source');
        $this->assertNull($this->version($q)->rich_content);
    }

    // 07
    public function test_stale_rich_fingerprint_cannot_overwrite_new_content(): void
    {
        $q = $this->readyQuestion();
        $old = $this->payload($q, 'Perubahan lama');
        $this->saveRich($q, '**Perubahan terbaru**');
        $this->patchJson($this->routeFor($q, 'rich.update'), $old)
            ->assertUnprocessable()->assertJsonValidationErrors('fingerprint');
        $this->assertSame('Perubahan terbaru', $this->version($q)->prompt);
    }

    // 08
    public function test_basic_editor_preserves_unchanged_formats_and_removes_changed_fields(): void
    {
        $q = $this->readyQuestion();
        $this->saveRich($q, "**Soal**\nLanjutan");
        $this->saveRich($q, '**Jawaban A**', 'item_01');
        $payload = $this->basicPayload($q, "Soal\r\nLanjutan");
        $this->patch($this->routeFor($q, 'objective.update'), $payload)->assertSessionHasNoErrors();
        $this->assertArrayHasKey('prompt', $this->version($q)->rich_content);
        $this->assertArrayHasKey('item_01', $this->version($q)->rich_content);
        $payload['items'][0]['content'] = 'Jawaban A baru';
        $this->patch($this->routeFor($q, 'objective.update'), $payload)->assertSessionHasNoErrors();
        $this->assertArrayHasKey('prompt', $this->version($q)->rich_content);
        $this->assertArrayNotHasKey('item_01', $this->version($q)->rich_content);
        // Reverting the base text must not resurrect old markup.
        $payload['items'][0]['content'] = 'Jawaban A';
        $this->patch($this->routeFor($q, 'objective.update'), $payload)->assertSessionHasNoErrors();
        $this->assertArrayNotHasKey('item_01', $this->version($q)->rich_content);
    }

    // 09
    public function test_written_basic_editor_clears_changed_prompt_format_but_preserves_answers(): void
    {
        $q = $this->readyQuestion('short_answer');
        $this->saveRich($q, '**Isian**');
        $this->patch($this->routeFor($q, 'written.update'), $this->basicPayload($q, 'Isian baru'))->assertSessionHasNoErrors();
        $v = $this->version($q);
        $this->assertNull($v->rich_content);
        $this->assertSame(1.0, app(QuestionCreditService::class)->credit($v, 'EMPAT'));
    }

    // 10
    public function test_all_six_types_support_rich_prompts_without_scoring_configuration_changes(): void
    {
        foreach (['single_choice', 'multiple_choice', 'categorical', 'matching', 'short_answer', 'essay'] as $type) {
            $q = $this->readyQuestion($type);
            $before = $this->version($q)->scoring_config;
            $response = $this->version($q)->response_config;
            $this->saveRich($q, '**Pertanyaan**');
            $this->assertEquals($before, $this->version($q)->scoring_config);
            $this->assertEquals($response, $this->version($q)->response_config);
        }
    }

    // 11
    public function test_invalid_document_structure_limits_and_fields_are_rejected(): void
    {
        $q = $this->readyQuestion();
        foreach (["| X | Y |\n| 1 |", '::math', '::image 0 Gambar', str_repeat('A', 16001), str_repeat("a\n", 161), '   '] as $source) {
            $this->patchJson($this->routeFor($q, 'rich.update'), $this->payload($q, $source))
                ->assertUnprocessable()->assertJsonValidationErrors('source');
        }
        $this->patchJson($this->routeFor($q, 'rich.update'), $this->payload($q, 'Isi', 'item_99'))
            ->assertUnprocessable()->assertJsonValidationErrors('field');
        $this->assertNull($this->version($q)->rich_content);
    }

    // 12
    public function test_protected_fields_cannot_modify_scoring_or_publication(): void
    {
        $q = $this->readyQuestion();
        foreach (['status' => 'published', 'scoring_config' => [], 'school_id' => 999] as $key => $value) {
            $this->patchJson($this->routeFor($q, 'rich.update'), $this->payload($q, 'Isi') + [$key => $value])
                ->assertUnprocessable()->assertJsonValidationErrors($key);
        }
        $this->assertTrue($this->version($q)->isDraft());
    }

    // 13
    public function test_valid_image_is_reencoded_stored_privately_and_served_with_headers(): void
    {
        $q = $this->readyQuestion();
        $media = $this->upload($q);
        Storage::disk('question_media')->assertExists($media->path);
        $this->assertSame('image/png', $media->mime);
        $this->assertSame(100, $media->width);
        $this->assertSame(80, $media->height);
        $this->assertSame($media->bytes, strlen(Storage::disk('question_media')->get($media->path)));
        $this->assertArrayNotHasKey('path', $media->toArray());
        $response = $this->get($this->routeFor($q, 'media.show', 'admin', ['media' => $media->id]))
            ->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertTrue($response->baseResponse->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue($response->baseResponse->headers->hasCacheControlDirective('private'));
    }

    // 14
    public function test_svg_disguised_as_png_and_oversized_files_are_rejected(): void
    {
        $q = $this->readyQuestion();
        foreach ([
            UploadedFile::fake()->createWithContent('fake.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            UploadedFile::fake()->create('large.png', 2049, 'image/png')
        ] as $file) {
            $this->post($this->routeFor($q, 'media.store'), ['version_id' => $this->version($q)->id, 'image' => $file])
                ->assertSessionHasErrors('image');
        }
        $this->assertDatabaseCount('question_media', 0);
        $this->assertSame([], Storage::disk('question_media')->allFiles());
    }

    // 15
    public function test_images_with_excessive_dimensions_are_rejected(): void
    {
        $q = $this->readyQuestion();
        $this->post($this->routeFor($q, 'media.store'), [
            'version_id' => $this->version($q)->id,
            'image' => UploadedFile::fake()->image('wide.png', 2401, 10),
        ])->assertSessionHasErrors('image');
        $this->assertDatabaseCount('question_media', 0);
    }

    // 16
    public function test_media_can_be_used_in_prompt_and_option_and_escaped_alt_text(): void
    {
        $q = $this->readyQuestion();
        $media = $this->upload($q);
        $this->saveRich($q, "Lihat gambar berikut.\n::image {$media->id} Diagram A");
        $this->saveRich($q, '::image ' . $media->id . ' Diagram "A" <b>', 'item_01');
        $this->get($this->routeFor($q, 'rich.edit'))->assertOk()
            ->assertSee('alt="Diagram &quot;A&quot; &lt;b&gt;"', false);
        $this->assertSame('Diagram "A" <b>', $this->version($q)->options()->where('option_key', 'item_01')->firstOrFail()->content);
    }

    // 17
    public function test_foreign_origin_media_cannot_be_referenced_or_read_even_in_same_subject(): void
    {
        $first = $this->readyQuestion();
        $second = $this->readyQuestion();
        $media = $this->upload($first);
        $this->patchJson($this->routeFor($second, 'rich.update'), $this->payload($second, "::image {$media->id} Diagram"))
            ->assertUnprocessable()->assertJsonValidationErrors('source');
        $this->get($this->routeFor($second, 'media.show', 'admin', ['media' => $media->id]))->assertNotFound();
    }

    // 18
    public function test_stimulus_is_shared_with_media_and_replacement_preserves_old_snapshot(): void
    {
        $first = $this->readyQuestion();
        $second = $this->readyQuestion('essay');
        $media = $this->upload($first);
        $id = $this->stimulus($first, "**Bacaan**\n::image {$media->id} Diagram");
        $this->patch($this->routeFor($second, 'stimulus.update'), ['version_id' => $this->version($second)->id, 'stimulus_id' => $id])
            ->assertSessionHasNoErrors();
        $this->get($this->routeFor($second, 'media.show', 'admin', ['media' => $media->id]))->assertOk();
        $this->get($this->routeFor($second, 'rich.edit'))->assertOk()->assertSee('<strong>Bacaan</strong>', false);
        $newId = $this->stimulus($first, 'Bacaan pengganti');
        $this->assertNotSame($id, $newId);
        $this->assertEquals($id, $this->version($second)->stimulus_id);
        $this->assertDatabaseHas('question_stimuli', ['id' => $id, 'rich_source' => "**Bacaan**\n::image {$media->id} Diagram"]);
        $this->patch($this->routeFor($second, 'stimulus.update'), ['version_id' => $this->version($second)->id, 'stimulus_id' => null])
            ->assertSessionHasNoErrors();
        $this->assertNull($this->version($second)->stimulus_id);
        $this->get($this->routeFor($second, 'media.show', 'admin', ['media' => $media->id]))->assertNotFound();
    }

    // 19
    public function test_stimulus_from_another_subject_and_another_school_is_rejected(): void
    {
        $q = $this->readyQuestion();
        $otherSubject = app(MasterCatalogService::class)->saveSubject($this->school, [
            'code' => 'INF',
            'name' => 'Informatika',
            'is_active' => true,
        ]);
        $otherQ = $this->readyQuestion(subjectId: $otherSubject->id);
        $otherStimulus = $this->stimulus($otherQ);
        $this->patchJson($this->routeFor($q, 'stimulus.update'), ['version_id' => $this->version($q)->id, 'stimulus_id' => $otherStimulus])
            ->assertUnprocessable()->assertJsonValidationErrors('stimulus_id');
        $otherSchool = School::factory()->create();
        $otherAdmin = User::factory()->for($otherSchool)->admin()->create();
        $subject = app(MasterCatalogService::class)->saveSubject($otherSchool, ['code' => 'MTK', 'name' => 'Matematika', 'is_active' => true]);
        $foreignStimulus = DB::table('question_stimuli')->insertGetId([
            'school_id' => $otherSchool->id,
            'subject_id' => $subject->id,
            'created_by' => $otherAdmin->id,
            'title' => 'Foreign',
            'content' => 'Foreign content',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->patchJson($this->routeFor($q, 'stimulus.update'), ['version_id' => $this->version($q)->id, 'stimulus_id' => $foreignStimulus])
            ->assertUnprocessable()->assertJsonValidationErrors('stimulus_id');
    }

    // 20
    public function test_published_versions_and_stale_version_ids_are_protected(): void
    {
        $q = $this->readyQuestion();
        $v = $this->version($q);
        $this->saveRich($q, '**Soal tetap**');
        DB::table('question_versions')->where('id', $v->id)->update(['status' => 'published', 'published_at' => now()]);
        $this->patchJson($this->routeFor($q, 'rich.update'), $this->payload($q, 'Tidak boleh berubah'))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->postJson($this->routeFor($q, 'stimuli.store'), ['version_id' => $v->id, 'title' => 'Baru', 'source' => 'Baru'])
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->patchJson($this->routeFor($q, 'stimulus.update'), ['version_id' => $v->id, 'stimulus_id' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->post($this->routeFor($q, 'media.store'), ['version_id' => $v->id, 'image' => UploadedFile::fake()->image('test.png')])
            ->assertSessionHasErrors('version_id');
        DB::table('question_versions')->insert([
            'school_id' => $q->school_id,
            'subject_id' => $q->subject_id,
            'question_id' => $q->id,
            'created_by' => $q->created_by,
            'version_number' => 2,
            'status' => 'draft',
            'title' => 'Versi baru',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payload = $this->payload($q, 'Isi baru');
        $payload['version_id'] = $v->id;
        $this->patchJson($this->routeFor($q, 'rich.update'), $payload)->assertUnprocessable()->assertJsonValidationErrors('version_id');
        $this->assertSame('Soal tetap', $v->fresh()->prompt);
        $this->assertDatabaseCount('question_media', 0);
    }

    // 21
    public function test_teacher_can_manage_own_question_and_reuse_own_stimulus(): void
    {
        $first = $this->readyQuestion(actor: $this->teacher);
        $second = $this->readyQuestion('essay', $this->teacher);
        $this->get($this->routeFor($first, 'rich.edit', 'teacher'))->assertOk();
        $media = $this->upload($first, 'teacher');
        $this->saveRich($first, "**Soal Guru**\n::image {$media->id} Diagram", prefix: 'teacher');
        $id = $this->stimulus($first, "::image {$media->id} Diagram", 'teacher');
        $this->patch($this->routeFor($second, 'stimulus.update', 'teacher'), ['version_id' => $this->version($second)->id, 'stimulus_id' => $id])
            ->assertSessionHasNoErrors();
        $this->get($this->routeFor($second, 'media.show', 'teacher', ['media' => $media->id]))->assertOk();
    }

    // 22
    public function test_teacher_cannot_access_other_questions_or_media_and_revocation_blocks_access(): void
    {
        $own = $this->readyQuestion(actor: $this->teacher);
        $ownMedia = $this->upload($own, 'teacher');
        $other = $this->readyQuestion();
        $otherMedia = $this->upload($other);
        $stimulus = $this->stimulus($other);
        $this->actingAs($this->teacher)->get($this->routeFor($other, 'rich.edit', 'teacher'))->assertNotFound();
        $this->get($this->routeFor($other, 'media.show', 'teacher', ['media' => $otherMedia->id]))->assertNotFound();
        $this->patchJson($this->routeFor($own, 'stimulus.update', 'teacher'), ['version_id' => $this->version($own)->id, 'stimulus_id' => $stimulus])
            ->assertUnprocessable()->assertJsonValidationErrors('stimulus_id');
        $assignment = $this->teacher->teachingAssignments()->firstOrFail();
        app(TeacherAssignmentService::class)->setStatus($this->school, $this->teacher->id, $assignment->id, false);
        $this->patchJson($this->routeFor($own, 'rich.update', 'teacher'), $this->payload($own, 'Isi'))->assertNotFound();
        $this->get($this->routeFor($own, 'media.show', 'teacher', ['media' => $ownMedia->id]))->assertNotFound();
    }

    // 23
    public function test_student_cannot_access_any_rich_editor_or_media_route(): void
    {
        $q = $this->readyQuestion();
        $media = $this->upload($q);
        $student = User::factory()->for($this->school)->student()->create();
        $this->actingAs($student);
        foreach (['admin', 'teacher'] as $prefix) {
            $this->get($this->routeFor($q, 'rich.edit', $prefix))->assertForbidden();
            $this->get($this->routeFor($q, 'media.show', $prefix, ['media' => $media->id]))->assertForbidden();
            $this->patchJson($this->routeFor($q, 'rich.update', $prefix), $this->payload($q, 'Isi'))->assertForbidden();
            $this->postJson($this->routeFor($q, 'media.store', $prefix), [])->assertForbidden();
            $this->postJson($this->routeFor($q, 'stimuli.store', $prefix), [])->assertForbidden();
            $this->patchJson($this->routeFor($q, 'stimulus.update', $prefix), [])->assertForbidden();
        }
    }

    // 24
    public function test_foreign_school_question_and_media_are_inaccessible(): void
    {
        $local = $this->readyQuestion();
        $foreign = School::factory()->create();
        $foreignAdmin = User::factory()->for($foreign)->admin()->create();
        $subject = app(MasterCatalogService::class)->saveSubject($foreign, ['code' => 'MTK', 'name' => 'Matematika', 'is_active' => true]);
        config(['cbt.school_code' => $foreign->code]);
        $q = $this->readyQuestion(actor: $foreignAdmin, subjectId: $subject->id);
        $media = $this->upload($q);
        config(['cbt.school_code' => $this->school->code]);
        $this->actingAs($this->admin)->get($this->routeFor($q, 'rich.edit'))->assertNotFound();
        $this->get($this->routeFor($local, 'media.show', 'admin', ['media' => $media->id]))->assertNotFound();
        $this->patchJson($this->routeFor($local, 'rich.update'), $this->payload($local, "::image {$media->id} Asing"))
            ->assertUnprocessable()->assertJsonValidationErrors('source');
    }

    // 25
    public function test_database_rejects_media_with_mismatched_school_and_origin_question(): void
    {
        $q = $this->readyQuestion();
        $foreign = School::factory()->create();
        $this->expectException(QueryException::class);
        DB::table('question_media')->insert([
            'school_id' => $foreign->id,
            'subject_id' => $q->subject_id,
            'origin_question_id' => $q->id,
            'created_by' => $this->admin->id,
            'path' => 'invalid.png',
            'mime' => 'image/png',
            'bytes' => 1,
            'width' => 1,
            'height' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}