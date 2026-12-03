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
use App\Services\Questions\DraftRevision;
use App\Services\Questions\QuestionPublicationService;
use App\Services\Questions\QuestionImportService;
use App\Services\Questions\QuestionImportTemplate;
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

class QuestionBankIntegrationTest extends TestCase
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
            'starts_on' => '2026-07-01', 'ends_on' => '2027-06-30',
        ]);
        $semester = $calendar->saveSemester($this->school, $year->id, [
            'number' => 1, 'starts_on' => '2026-07-01', 'ends_on' => '2026-12-31',
        ]);
        $calendar->activateYear($this->school, $year->id);
        $calendar->activateSemester($this->school, $year->id, $semester->id);
        $subject = $catalog->saveSubject($this->school, [
            'code' => 'MTK', 'name' => 'Matematika', 'is_active' => true,
        ]);
        $this->subjectId = $subject->id;
        $class = $catalog->saveSchoolClass($this->school, [
            'academic_year_id' => $year->id, 'grade' => 10, 'name' => 'A', 'is_active' => true,
        ]);
        app(TeacherAssignmentService::class)->create($this->school, $this->teacher->id, [
            'subject_id' => $subject->id, 'semester_id' => $semester->id, 'school_class_id' => $class->id,
        ]);
    }

    private function routeFor(Question $q, string $action, string $prefix = 'admin', array $extra = []): string
    {
        return route($prefix.'.questions.'.$action, ['question' => $q->id] + $extra);
    }

    private function version(Question $q): QuestionVersion
    {
        return $q->latestVersion()->firstOrFail();
    }

    private function draft(string $type = 'single_choice', ?User $actor = null, ?int $subjectId = null): Question
    {
        return $this->bank->createDraft($actor ?? $this->admin, [
            'subject_id' => $subjectId ?? $this->subjectId, 'type' => $type,
            'title' => 'Rich Question Testing',
        ]);
    }

    private function basicPayload(Question $q, string $prompt = 'Pertanyaan awal.'): array
    {
        $base = ['version_id' => $this->version($q)->id, 'prompt' => $prompt];
        return match ($q->type->value) {
            'single_choice' => $base + ['method' => 'all_or_nothing', 'items' => [
                ['content' => 'Jawaban A', 'correct' => '1'], ['content' => 'Jawaban B', 'correct' => '0'],
            ]],
            'multiple_choice' => $base + ['method' => 'proportional', 'items' => [
                ['content' => 'A', 'correct' => '1'], ['content' => 'B', 'correct' => '1'], ['content' => 'C', 'correct' => '0'],
            ]],
            'categorical', 'matching' => $base + ['method' => 'proportional', 'items' => [
                ['content' => 'Item A', 'target' => '0'], ['content' => 'Item B', 'target' => '1'],
            ], 'targets' => ['Target A', 'Target B']],
            'short_answer' => $base + ['case_sensitive' => '0', 'alternatives' => [
                ['text' => 'empat', 'credit_percent' => '100'],
            ]],
            'essay' => $base + ['guidance' => 'Pedoman rahasia', 'criteria' => [
                ['description' => 'Konsep', 'max_points' => '20'],
            ]],
        };
    }

    private function readyQuestion(string $type = 'single_choice', ?User $actor = null, ?int $subjectId = null): Question
    {
        $actor ??= $this->admin;
        $q = $this->draft($type, $actor, $subjectId);
        $action = $q->type->usesOptions() ? 'objective.update' : 'written.update';
        $prefix = $actor->isTeacher() ? 'teacher' : 'admin';
        $this->actingAs($actor)->patch($this->routeFor($q, $action, $prefix), $this->basicPayload($q) + $this->token($q))
            ->assertSessionHasNoErrors();
        return $q;
    }

    private function payload(Question $q, string $source, string $field = 'prompt'): array
    {
        $v = $this->version($q);
        $fields = RichQuestionService::fields($v);
        return ['version_id' => $v->id, 'field' => $field,
            'fingerprint' => $this->rich->fingerprint($v, $field, $fields[$field] ?? ''), 'source' => $source];
    }

    private function saveRich(Question $q, string $source, string $field = 'prompt', string $prefix = 'admin'): void
    {
        $this->patch($this->routeFor($q, 'rich.update', $prefix), $this->payload($q, $source, $field) + $this->token($q))
            ->assertRedirect($this->routeFor($q, 'rich.edit', $prefix, ['field' => $field]))
            ->assertSessionHasNoErrors();
    }

    private function upload(Question $q, string $prefix = 'admin'): QuestionMedia
    {
        $this->post($this->routeFor($q, 'media.store', $prefix), [
            'version_id' => $this->version($q)->id,
            'image' => UploadedFile::fake()->image('figure.png', 100, 80),
        ] + $this->token($q))->assertSessionHasNoErrors();
        return QuestionMedia::query()->where('origin_question_id', $q->id)->latest('id')->firstOrFail();
    }

    private function stimulus(Question $q, string $source = 'Bacalah **teks** berikut.', string $prefix = 'admin'): int
    {
        $this->post($this->routeFor($q, 'stimuli.store', $prefix), [
            'version_id' => $this->version($q)->id, 'title' => 'Materi bersama', 'source' => $source,
        ] + $this->token($q))->assertSessionHasNoErrors();
        return (int) $this->version($q)->stimulus_id;
    }


    private function token(Question $q): array
    { return [DraftRevision::FIELD=>DraftRevision::token($this->version($q))]; }

    private function publicationPayload(Question $q): array
    { return ['version_id'=>$this->version($q)->id] + $this->token($q); }

    private function publish(Question $q,string $prefix='admin'): QuestionVersion
    {
        $this->post($this->routeFor($q,'publish',$prefix),$this->publicationPayload($q))
            ->assertRedirect($this->routeFor($q,'edit',$prefix))->assertSessionHasNoErrors();
        $v=$this->version($q);
        $this->assertSame('published',$v->status->value);
        $this->assertNotNull($v->published_at);
        return $v;
    }

    private function revise(Question $q,string $prefix='admin'): QuestionVersion
    {
        $this->post($this->routeFor($q,'revise',$prefix),$this->token($q))
            ->assertRedirect($this->routeFor($q,'edit',$prefix))->assertSessionHasNoErrors();
        $v=$this->version($q);
        $this->assertTrue($v->isDraft());
        return $v;
    }

    private function snapshot(QuestionVersion $v): array
    { return [$v->fresh()->getRawOriginal(),$v->options()->get()->map(fn($o)=>$o->getRawOriginal())->all()]; }

    // 01
    public function test_both_portals_have_lifecycle_routes_and_token_forms(): void
    {
        foreach ([[$this->admin,'admin'],[$this->teacher,'teacher']] as [$actor,$prefix]) {
            $q=$this->readyQuestion('single_choice',$actor);
            $this->get($this->routeFor($q,'edit',$prefix))->assertOk()->assertSee('Publikasikan Soal')
                ->assertSee('name="_draft_revision"',false)->assertSee(DraftRevision::token($this->version($q)));
            $this->get($this->routeFor($q,'rich.edit',$prefix))->assertOk()->assertSee('name="_draft_revision"',false);
            $this->get($this->routeFor($q,'versions.index',$prefix))->assertOk();
            foreach (['publish','revise','versions.index','versions.show','versions.media'] as $action) {
                $this->assertTrue(\Illuminate\Support\Facades\Route::has($prefix.'.questions.'.$action));
            }
        }
    }

    // 02
    public function test_all_six_types_can_be_published_without_changing_scoring(): void
    {
        foreach (['single_choice','multiple_choice','categorical','matching','short_answer','essay'] as $type) {
            $q=$this->readyQuestion($type);
            $before=$this->version($q);
            $after=$this->publish($q);
            $this->assertSame($before->id,$after->id);
            $this->assertEquals($before->scoring_config,$after->scoring_config);
            $this->assertEquals($before->response_config,$after->response_config);
            $this->assertSame($before->draft_revision+1,$after->draft_revision);
            $this->assertSame(1,$q->publishedVersions()->count());
        }
        $this->assertDatabaseCount('questions',6);
    }

    // 03
    public function test_incomplete_draft_cannot_be_published(): void
    {
        $q=$this->draft();
        $this->actingAs($this->admin)->postJson($this->routeFor($q,'publish'),$this->publicationPayload($q))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->assertTrue($this->version($q)->isDraft());
        $this->assertSame(0,$this->version($q)->draft_revision);
    }

    // 04
    public function test_corrupted_scoring_configuration_cannot_be_published(): void
    {
        $q=$this->readyQuestion(); $v=$this->version($q);
        $config=$v->scoring_config; $config['correct_option_keys']=['unknown'];
        $v->scoring_config=$config; $v->save(); // test-only corruption
        $this->postJson($this->routeFor($q,'publish'),$this->publicationPayload($q))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->assertTrue($this->version($q)->isDraft());
    }

    // 05
    public function test_corrupted_option_group_cannot_be_published(): void
    {
        $q=$this->readyQuestion(); $v=$this->version($q);
        $v->options()->where('option_key','item_01')->update(['group_key'=>'target']);
        $this->postJson($this->routeFor($q,'publish'),$this->publicationPayload($q))->assertUnprocessable();
        $this->assertTrue($this->version($q)->isDraft());
    }

    // 06
    public function test_publication_rejects_inconsistent_rich_content(): void
    {
        $q=$this->readyQuestion(); $v=$this->version($q);
        $v->rich_content=['prompt'=>['source'=>'**Unrelated**','plain'=>$v->prompt]]; $v->save();
        $this->postJson($this->routeFor($q,'publish'),$this->publicationPayload($q))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->assertTrue($this->version($q)->isDraft());
    }

    // 07
    public function test_missing_referenced_image_blocks_publication(): void
    {
        $q=$this->readyQuestion(); $media=$this->upload($q);
        $this->saveRich($q,"::image {$media->id} Diagram");
        Storage::disk('question_media')->delete($media->path);
        $this->postJson($this->routeFor($q,'publish'),$this->publicationPayload($q))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->assertTrue($this->version($q)->isDraft());
    }

    // 08
    public function test_published_versions_are_read_only_for_all_existing_editor_actions(): void
    {
        $q=$this->readyQuestion(); $v=$this->publish($q); $before=$this->snapshot($v);
        $this->patchJson($this->routeFor($q,'update'),['title'=>'Changed']+$this->token($q))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->patchJson($this->routeFor($q,'objective.update'),$this->basicPayload($q)+$this->token($q))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->patchJson($this->routeFor($q,'rich.update'),$this->payload($q,'Changed')+$this->token($q))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->patchJson($this->routeFor($q,'stimulus.update'),['version_id'=>$v->id,'stimulus_id'=>null]+$this->token($q))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->postJson($this->routeFor($q,'stimuli.store'),['version_id'=>$v->id,'title'=>'New','source'=>'New']+$this->token($q))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->post($this->routeFor($q,'media.store'),['version_id'=>$v->id,'image'=>UploadedFile::fake()->image('x.png')]+$this->token($q))
            ->assertSessionHasErrors('version_id');
        $this->assertSame($before,$this->snapshot($v));
        $written=$this->readyQuestion('essay'); $wv=$this->publish($written);
        $this->patchJson($this->routeFor($written,'written.update'),$this->basicPayload($written)+$this->token($written))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->assertFalse($wv->fresh()->isDraft());
    }

    // 09
    public function test_repeated_publication_does_not_mutate_original_snapshot(): void
    {
        $q=$this->readyQuestion(); $v=$this->publish($q); $before=$this->snapshot($v);
        $this->postJson($this->routeFor($q,'publish'),$this->publicationPayload($q))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->assertSame($before,$this->snapshot($v));
    }

    // 10
    public function test_revision_copies_options_scoring_rich_and_stimulus_without_copying_files(): void
    {
        $q=$this->readyQuestion(); $media=$this->upload($q);
        $this->saveRich($q,"**Perhatikan**\n::image {$media->id} Diagram");
        $stimulusId=$this->stimulus($q); $old=$this->publish($q); $before=$this->snapshot($old);
        $new=$this->revise($q);
        $this->assertSame(2,$new->version_number);
        $this->assertSame(0,$new->draft_revision);
        $this->assertEquals($old->scoring_config,$new->scoring_config);
        $this->assertEquals($old->response_config,$new->response_config);
        $this->assertEquals($old->rich_content,$new->rich_content);
        $this->assertEquals($stimulusId,$new->stimulus_id);
        $this->assertSame($old->options()->pluck('option_key')->all(),$new->options()->pluck('option_key')->all());
        $this->assertNotSame($old->options()->pluck('id')->all(),$new->options()->pluck('id')->all());
        $this->assertNull($new->published_at);
        $this->assertDatabaseCount('question_media',1);
        $this->assertDatabaseCount('question_stimuli',1);
        $this->assertSame($before,$this->snapshot($old));
    }

    // 11
    public function test_new_draft_does_not_replace_published_version_and_second_publication_is_preserved(): void
    {
        $q=$this->readyQuestion(); $old=$this->publish($q); $before=$this->snapshot($old);
        $new=$this->revise($q);
        $this->assertSame($old->id,$q->publishedVersions()->orderByDesc('version_number')->firstOrFail()->id);
        $data=$this->basicPayload($q,'Pertanyaan revisi.'); $data['items'][0]['correct']='0'; $data['items'][1]['correct']='1';
        $this->patch($this->routeFor($q,'objective.update'),$data+$this->token($q))->assertSessionHasNoErrors();
        $published=$this->publish($q);
        $this->assertSame($new->id,$published->id);
        $this->assertSame(2,$q->publishedVersions()->count());
        $this->assertSame($before,$this->snapshot($old));
        $credit=app(QuestionCreditService::class);
        $this->assertSame(1.0,$credit->credit($old->fresh(),['item_01']));
        $this->assertSame(0.0,$credit->credit($published,['item_01']));
    }

    // 12
    public function test_cannot_create_revision_when_latest_is_draft(): void
    {
        $q=$this->readyQuestion();
        $this->postJson($this->routeFor($q,'revise'),$this->token($q))
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        $this->assertSame(1,$q->versions()->count());
    }

    // 13
    public function test_stale_revision_creation_token_cannot_create_duplicate_draft(): void
    {
        $q=$this->readyQuestion(); $this->publish($q); $oldToken=$this->token($q);
        $this->revise($q);
        $this->postJson($this->routeFor($q,'revise'),$oldToken)->assertStatus(409);
        $this->assertSame(2,$q->versions()->count());
        $this->assertSame(1,$q->versions()->where('status','draft')->count());
    }

    // 14
    public function test_missing_token_is_rejected_on_all_existing_mutation_routes(): void
    {
        $q=$this->readyQuestion(); $v=$this->version($q);
        foreach (['update','objective.update','written.update','rich.update','stimulus.update'] as $action) {
            $this->patchJson($this->routeFor($q,$action),[])->assertStatus(409);
        }
        foreach (['media.store','stimuli.store','publish','revise'] as $action) {
            $this->postJson($this->routeFor($q,$action),[])->assertStatus(409);
        }
        $this->assertSame($v->draft_revision,$this->version($q)->draft_revision);
    }

    // 15
    public function test_same_version_metadata_and_content_conflict_is_rejected(): void
    {
        $q=$this->readyQuestion(); $old=$this->token($q); $oldData=$this->basicPayload($q,'Tab B');
        $this->patch($this->routeFor($q,'update'),['title'=>'Tab A']+$old)->assertSessionHasNoErrors();
        $this->patchJson($this->routeFor($q,'objective.update'),$oldData+$old)->assertStatus(409);
        $this->assertSame('Tab A',$this->version($q)->title);
        $this->assertSame('Pertanyaan awal.',$this->version($q)->prompt);
        $this->patch($this->routeFor($q,'objective.update'),$oldData+$this->token($q))->assertSessionHasNoErrors();
        $this->assertSame('Tab B',$this->version($q)->prompt);
    }

    // 16
    public function test_same_version_written_update_conflict_is_rejected(): void
    {
        $q=$this->readyQuestion('short_answer'); $old=$this->token($q);
        $this->patch($this->routeFor($q,'written.update'),$this->basicPayload($q,'First')+$old)->assertSessionHasNoErrors();
        $this->patchJson($this->routeFor($q,'written.update'),$this->basicPayload($q,'Second')+$old)->assertStatus(409);
        $this->assertSame('First',$this->version($q)->prompt);
    }

    // 17
    public function test_stale_rich_and_stimulus_forms_are_rejected_after_other_changes(): void
    {
        $q=$this->readyQuestion(); $old=$this->token($q); $payload=$this->payload($q,'**New**');
        $this->stimulus($q);
        $this->patchJson($this->routeFor($q,'rich.update'),$payload+$old)->assertStatus(409);
        $old=$this->token($q); $this->saveRich($q,'**New**');
        $this->patchJson($this->routeFor($q,'stimulus.update'),['version_id'=>$this->version($q)->id,'stimulus_id'=>null]+$old)->assertStatus(409);
        $this->assertNotNull($this->version($q)->stimulus_id);
    }

    // 18
    public function test_stale_media_upload_rolls_back_metadata_and_cleans_file(): void
    {
        $q=$this->readyQuestion(); $old=$this->token($q);
        $this->patch($this->routeFor($q,'update'),['title'=>'New']+$old)->assertSessionHasNoErrors();
        $this->post($this->routeFor($q,'media.store'),['version_id'=>$this->version($q)->id,
            'image'=>UploadedFile::fake()->image('stale.png',40,30)]+$old)->assertStatus(409);
        $this->assertDatabaseCount('question_media',0);
        $this->assertSame([],Storage::disk('question_media')->allFiles());
    }

    // 19
    public function test_validation_failure_does_not_advance_revision_and_stale_publish_is_rejected(): void
    {
        $q=$this->readyQuestion(); $old=$this->token($q);
        $this->patchJson($this->routeFor($q,'objective.update'),$this->basicPayload($q)+['status'=>'published']+$old)->assertUnprocessable();
        $this->assertSame($old,$this->token($q));
        $payload=$this->publicationPayload($q);
        $this->patch($this->routeFor($q,'update'),['title'=>'New']+$old)->assertSessionHasNoErrors();
        $this->postJson($this->routeFor($q,'publish'),$payload)->assertStatus(409);
        $this->assertTrue($this->version($q)->isDraft());
    }

    // 20
    public function test_teacher_can_publish_and_revise_own_questions_but_not_other_questions(): void
    {
        $foreign=$this->readyQuestion();
        $q=$this->readyQuestion('essay',$this->teacher);
        $this->publish($q,'teacher'); $this->revise($q,'teacher');
        $this->postJson($this->routeFor($foreign,'publish','teacher'),$this->publicationPayload($foreign))->assertNotFound();
        $assignment=$this->teacher->teachingAssignments()->firstOrFail();
        app(TeacherAssignmentService::class)->setStatus($this->school,$this->teacher->id,$assignment->id,false);
        $this->postJson($this->routeFor($q,'publish','teacher'),$this->publicationPayload($q))->assertNotFound();
        $this->get($this->routeFor($q,'versions.index','teacher'))->assertNotFound();
    }

    // 21
    public function test_cross_school_publication_and_history_are_blocked(): void
    {
        $school=School::factory()->create(); $actor=User::factory()->for($school)->admin()->create();
        $subject=app(MasterCatalogService::class)->saveSubject($school,['code'=>'MTK','name'=>'Math','is_active'=>true]);
        $q=$this->bank->createDraft($actor,['subject_id'=>$subject->id,'type'=>'essay','title'=>'Foreign']);
        $this->actingAs($this->admin)->postJson($this->routeFor($q,'publish'),$this->publicationPayload($q))->assertNotFound();
        $this->postJson($this->routeFor($q,'revise'),$this->token($q))->assertNotFound();
        $this->get($this->routeFor($q,'versions.index'))->assertNotFound();
    }

    // 22
    public function test_students_cannot_access_lifecycle_or_historical_media_routes(): void
    {
        $q=$this->readyQuestion(); $v=$this->publish($q);
        $student=User::factory()->for($this->school)->student()->create(); $this->actingAs($student);
        foreach (['admin','teacher'] as $prefix) {
            $this->postJson($this->routeFor($q,'publish',$prefix),$this->publicationPayload($q))->assertForbidden();
            $this->postJson($this->routeFor($q,'revise',$prefix),$this->token($q))->assertForbidden();
            $this->get($this->routeFor($q,'versions.index',$prefix))->assertForbidden();
            $this->get($this->routeFor($q,'versions.show',$prefix,['version'=>$v->id]))->assertForbidden();
            $this->get($this->routeFor($q,'versions.media',$prefix,['version'=>$v->id,'media'=>1]))->assertForbidden();
        }
    }

    // 23
    public function test_historical_shared_stimulus_media_remains_available_but_unreferenced_media_is_denied(): void
    {
        $origin=$this->readyQuestion(); $media=$this->upload($origin);
        $sid=$this->stimulus($origin,"::image {$media->id} Diagram");
        $q=$this->readyQuestion();
        $this->patch($this->routeFor($q,'stimulus.update'),['version_id'=>$this->version($q)->id,'stimulus_id'=>$sid]+$this->token($q))->assertSessionHasNoErrors();
        $old=$this->publish($q); $this->revise($q);
        $this->patch($this->routeFor($q,'stimulus.update'),['version_id'=>$this->version($q)->id,'stimulus_id'=>null]+$this->token($q))->assertSessionHasNoErrors();
        $url=$this->routeFor($q,'versions.media','admin',['version'=>$old->id,'media'=>$media->id]);
        $this->get($url)->assertOk()->assertHeader('X-Content-Type-Options','nosniff');
        $this->get($this->routeFor($q,'versions.media','admin',['version'=>$this->version($q)->id,'media'=>$media->id]))->assertNotFound();
        $this->get($this->routeFor($q,'versions.show','admin',['version'=>$old->id]))->assertOk()->assertSee($url);
        $this->get($this->routeFor($origin,'versions.show','admin',['version'=>$old->id]))->assertNotFound();
    }

    // 24
    public function test_excel_and_word_imported_drafts_can_be_published_and_scored(): void
    {
        $template=app(QuestionImportTemplate::class); $import=app(QuestionImportService::class);
        $this->actingAs($this->admin);
        foreach (['xlsx','docx'] as $format) {
            $file=UploadedFile::fake()->createWithContent('sample.'.$format,$template->{$format}($template->sample()));
            $preview=$import->preview($this->admin,'integration-session',$this->subjectId,$file);
            $this->assertTrue($preview['valid']);
            $this->assertSame(6,$import->commit($this->admin,'integration-session',$preview['token']));
        }
        foreach ($this->school->questions()->get() as $q) {
            $v=$this->publish($q); $credit=app(QuestionCreditService::class)->credit($v,null);
            if ($q->type->value==='essay') { $this->assertNull($credit); }
            else { $this->assertSame(0.0,$credit); }
        }
        $this->assertDatabaseCount('question_imports',2);
        $this->assertDatabaseCount('question_import_items',12);
        $this->assertSame(12,QuestionVersion::query()->where('status','published')->count());
    }

    // 25
    public function test_revision_token_is_version_specific_and_old_version_is_immutable(): void
    {
        $q=$this->readyQuestion('essay'); $old=$this->publish($q); $before=$this->snapshot($old);
        $token=$this->token($q); $new=$this->revise($q);
        $this->patchJson($this->routeFor($q,'update'),['title'=>'Stale']+$token)->assertStatus(409);
        $this->patchJson($this->routeFor($q,'written.update'),array_replace($this->basicPayload($q),['version_id'=>$old->id])+$this->token($q))
            ->assertUnprocessable()->assertJsonValidationErrors('version_id');
        $this->assertSame($before,$this->snapshot($old));
        $this->assertSame($new->draft_revision,$this->version($q)->draft_revision);
        $this->assertArrayNotHasKey('scoring_config',$new->toArray());
        $this->assertArrayNotHasKey('rich_content',$new->toArray());
    }
}