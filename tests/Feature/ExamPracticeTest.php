<?php

namespace Tests\Feature;

use App\Models\{ExamPackage, ExamVersion, Question, QuestionVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService, ExamQuestionService, ExamPracticeService};
use App\Services\Questions\{QuestionBankService, ObjectiveQuestionService, WrittenQuestionService, QuestionPublicationService, DraftRevision, QuestionCreditService};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Route, Storage};
use Tests\TestCase;

class ExamPracticeTest extends TestCase
{
    use RefreshDatabase;
    private School $school;
    private User $admin;
    private int $subjectId;
    private int $semesterId;
    private int $classId;
    private ExamFoundationService $exams;
    private ExamConfigurationService $config;
    private QuestionBankService $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('question_media');
        $this->school = School::factory()->create();
        $this->admin = User::factory()->for($this->school)->admin()->create();
        config(['cbt.school_code'=>$this->school->code]);
        $this->exams = app(ExamFoundationService::class);
        $this->config = app(ExamConfigurationService::class);
        $this->bank = app(QuestionBankService::class);
        [$this->subjectId,$this->semesterId,$this->classId] = $this->academic($this->school);
    }

    private function academic(School $school): array
    {
        $calendar = app(AcademicCalendarService::class);
        $catalog = app(MasterCatalogService::class);
        $year = $calendar->saveYear($school,['starts_on'=>'2026-07-01','ends_on'=>'2027-06-30']);
        $semester = $calendar->saveSemester($school,$year->id,['number'=>1,'starts_on'=>'2026-07-01','ends_on'=>'2026-12-31']);
        $calendar->activateYear($school,$year->id);
        $calendar->activateSemester($school,$year->id,$semester->id);
        $subject = $catalog->saveSubject($school,['code'=>'MTK','name'=>'Matematika','is_active'=>true]);
        $class = $catalog->saveSchoolClass($school,['academic_year_id'=>$year->id,'grade'=>10,'name'=>'A','is_active'=>true]);
        return [$subject->id,$semester->id,$class->id];
    }

    private function configPayload(ExamPackage $p, array $extra = [], ?int $classId = null): array
    {
        return array_replace($this->ref($p), [
            'class_ids'=>[$classId ?? $this->classId], 'duration_minutes'=>90,
            'submit_mode'=>'flexible','navigation_mode'=>'free','scoring_mode'=>'regular','weight_mode'=>'equal',
            'shuffle_questions'=>'0','shuffle_answers'=>'1','show_result'=>'0','violation_tolerance'=>2,
        ],$extra);
    }

    private function package(bool $configured = true, array $extra = [], ?User $actor = null, ?array $context = null): ExamPackage
    {
        $actor ??= $this->admin;
        [$subject,$semester,$class] = $context ?? [$this->subjectId,$this->semesterId,$this->classId];
        $period = $this->exams->createPeriod($actor,['semester_id'=>$semester,'code'=>'PAS-01','name'=>'PAS',
            'starts_on'=>'2026-12-01','ends_on'=>'2026-12-15']);
        $p = $this->exams->createPackage($actor,['exam_period_id'=>$period->id,'subject_id'=>$subject,'title'=>'PAS Matematika']);
        return $configured ? $this->config->save($actor,$p->id,$this->configPayload($p,$extra,$class)) : $p;
    }

    private function question(string $type = 'single_choice', string $title = 'Aljabar', bool $publish = true,
        ?User $actor = null, ?int $subject = null): Question
    {
        $actor ??= $this->admin;
        $q = $this->bank->createDraft($actor,['subject_id'=>$subject ?? $this->subjectId,'type'=>$type,
            'title'=>$title,'competency'=>'Kompetensi contoh']);
        if (! $publish) return $q;
        $v = $this->version($q);
        $base = ['version_id'=>$v->id,'prompt'=>'Pertanyaan contoh.'];
        $payload = match ($type) {
            'single_choice' => $base+['method'=>'all_or_nothing','items'=>[['content'=>'A','correct'=>'1'],['content'=>'B','correct'=>'0']]],
            'multiple_choice' => $base+['method'=>'proportional','items'=>[['content'=>'A','correct'=>'1'],['content'=>'B','correct'=>'1'],['content'=>'C','correct'=>'0']]],
            'categorical','matching' => $base+['method'=>'proportional','items'=>[['content'=>'A','target'=>'0'],['content'=>'B','target'=>'1']],'targets'=>['X','Y']],
            'short_answer' => $base+['case_sensitive'=>'0','alternatives'=>[['text'=>'empat','credit_percent'=>100]]],
            'essay' => $base+['guidance'=>'Pedoman','criteria'=>[['description'=>'Konsep','max_points'=>20]]],
        };
        $editor = $q->type->usesOptions() ? app(ObjectiveQuestionService::class) : app(WrittenQuestionService::class);
        $editor->save($actor,$q->id,$payload);
        $this->publish($q,$actor);
        return $q->fresh();
    }

    private function version(Question $q): QuestionVersion { return $q->latestVersion()->firstOrFail(); }
    private function publish(Question $q, ?User $actor = null): QuestionVersion
    {
        $v=$this->version($q);
        app(QuestionPublicationService::class)->publish($actor ?? $this->admin,$q->id,$v->id,DraftRevision::token($v));
        return $this->version($q);
    }
    private function revise(Question $q): QuestionVersion
    {
        $this->bank->revisePublished($this->admin,$q->id,DraftRevision::token($this->version($q)));
        return $this->version($q);
    }
    private function ref(ExamPackage $p): array
    { return ['version_id'=>$p->latestVersion->id,'draft_revision'=>$p->latestVersion->draft_revision]; }
    private function payload(ExamPackage $p, array $items, array $extra=[]): array
    { return array_replace($this->ref($p)+['selection'=>json_encode($items, JSON_THROW_ON_ERROR), 'duration_minutes'=>5, 'instructions'=>'Baca petunjuk dengan teliti.'], $extra); }
    private function item(QuestionVersion $v, int $points=1): array
    { return ['version_id'=>(string)$v->id,'weight_points'=>$points]; }
    private function url(ExamPackage $p, string $action='update'): string
    { return route('admin.exam-packages.practice.'.$action,$p->id); }
    private function save(ExamPackage $p, array $items, array $extra=[]): ExamPackage
    {
        $this->actingAs($this->admin)->patch($this->url($p),$this->payload($p,$items,$extra))
            ->assertRedirect($this->url($p,'edit'))->assertSessionHasNoErrors();
        return $p->fresh('latestVersion');
    }
    private function main(ExamPackage $p, array $items): ExamPackage
    { return app(ExamQuestionService::class)->save($this->admin,$p->id,$this->ref($p)+['selection'=>json_encode($items,JSON_THROW_ON_ERROR)]); }
    private function rows(ExamPackage $p): array
    { return $p->latestVersion()->firstOrFail()->practiceAssignments()->get()->map(fn($r)=>[(int)$r->question_version_id,$r->position])->all(); }
    private function catalog(ExamPackage $p, array $filter=[], bool $practice=true): array
    {
        $route=$practice ? $this->url($p,'catalog') : route('admin.exam-packages.questions.catalog',$p->id);
        return $this->actingAs($this->admin)->getJson($route.'?'.http_build_query($filter))->assertOk()->json();
    }
    private function sample(): QuestionVersion { return $this->version($this->question()); }

    public function test_practice_routes_and_unconfigured_default_are_available(): void
    {
        $p=$this->package();
        foreach(['edit','catalog','update'] as $action) $this->assertTrue(Route::has('admin.exam-packages.practice.'.$action));
        $response = $this->actingAs($this->admin)->get($this->url($p,'edit'))->assertOk()->assertSee('Simpan Pengaturan Latihan')->assertViewHas('settings',fn($s)=>$s['required']===true && $s['duration_minutes']===5);
        $this->assertSame(1, substr_count($response->getContent(), 'id="practice-duration"'));
        $this->assertSame(1, substr_count($response->getContent(), 'name="duration_minutes"'));
        $this->get(route('admin.exam-packages.edit',$p->id))->assertOk()->assertSee('Kelola Latihan');
        $this->assertNull($p->latestVersion->practice_config);
        $this->assertSame([], $this->rows($p));
    }
    public function test_unconfigured_exam_cannot_save_practice(): void
    {
        $p=$this->package(false); $v=$this->sample();
        $this->actingAs($this->admin)->get($this->url($p,'edit'))->assertOk()->assertDontSee('Simpan Pengaturan Latihan');
        $this->patchJson($this->url($p),$this->payload($p,[$this->item($v)]))->assertUnprocessable()->assertJsonValidationErrors('selection');
    }
    public function test_practice_saves_config_and_does_not_change_main_exam_duration_or_scoring(): void
    {
        $p=$this->package(); $a=$this->sample(); $b=$this->sample(); $p=$this->main($p,[$this->item($a,8)]);
        $config=$p->latestVersion->exam_config; $rev=$p->latestVersion->draft_revision;
        $p=$this->save($p,[$this->item($b)],['duration_minutes'=>7,'instructions'=>'Periksa koneksi.']);
        $this->assertEquals(['schema_version'=>1,'required'=>true,'duration_minutes'=>7,'instructions'=>'Periksa koneksi.'],$p->latestVersion->practice_config);
        $this->assertSame($config,$p->latestVersion->exam_config); $this->assertSame($rev+1,$p->latestVersion->draft_revision);
        $this->assertSame([[(int)$b->id,1]],$this->rows($p));
        $this->assertDatabaseHas('exam_version_questions',['exam_version_id'=>$p->latestVersion->id,'question_version_id'=>$a->id,'weight_points'=>8]);
        $this->get($this->url($p,'edit'))->assertOk()->assertViewHas('settings',fn($s)=>$s['duration_minutes']===7);
    }
    public function test_all_six_types_are_available_for_practice_without_weight_storage(): void
    {
        $p=$this->package(); $items=[]; $expected=[];
        foreach(['single_choice','multiple_choice','categorical','matching','short_answer','essay'] as $type){
            $v=$this->version($this->question($type)); $items[]=$this->item($v); $expected[]=[(int)$v->id,count($items)];
        }
        $p=$this->save($p,$items); $this->assertSame($expected,$this->rows($p));
        $this->assertDatabaseCount('exam_version_questions',0);
        $this->assertArrayNotHasKey('weight_points',(array)DB::table('exam_version_practice_questions')->first());
    }
    public function test_invalid_practice_duration_is_rejected(): void
    {
        $p=$this->package(); $v=$this->sample(); $this->actingAs($this->admin);
        foreach([0,-1,61,1.5,'bad',null] as $value) $this->patchJson($this->url($p),$this->payload($p,[$this->item($v)],['duration_minutes'=>$value]))->assertUnprocessable()->assertJsonValidationErrors('duration_minutes');
        $this->assertNull($p->latestVersion()->firstOrFail()->practice_config);
    }
    public function test_blank_and_oversized_instructions_are_rejected(): void
    {
        $p=$this->package(); $v=$this->sample(); $this->actingAs($this->admin);
        foreach(['','  ',"\u{00a0}",str_repeat('x',5001)] as $value) $this->patchJson($this->url($p),$this->payload($p,[$this->item($v)],['instructions'=>$value]))->assertUnprocessable()->assertJsonValidationErrors('instructions');
    }
    public function test_practice_requires_at_least_one_and_at_most_twenty_questions(): void
    {
        $p=$this->package(); $items=[];
        for($i=1;$i<=21;$i++) $items[]=['version_id'=>$i,'weight_points'=>1];
        $this->actingAs($this->admin)->patchJson($this->url($p),$this->payload($p,[]))->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->patchJson($this->url($p),$this->payload($p,$items))->assertUnprocessable()->assertJsonValidationErrors('selection');
    }
    public function test_invalid_selection_json_shape_is_rejected(): void
    {
        $p=$this->package(); $this->actingAs($this->admin);
        foreach(['{','{}','null','"text"','[1]','[[]]'] as $raw) $this->patchJson($this->url($p),$this->payload($p,[],['selection'=>$raw]))->assertUnprocessable();
    }
    public function test_practice_can_be_disabled_explicitly_and_reenabled(): void
    {
        $p=$this->package(); $v=$this->sample();
        $p=$this->save($p,[$this->item($v)]);
        $p=$this->save($p,[],['practice_enabled'=>'0','duration_minutes'=>0]);
        $this->assertFalse($p->latestVersion->practice_config['required']);
        $this->assertSame(0,$p->latestVersion->practice_config['duration_minutes']);
        $this->assertSame(0,$p->latestVersion->practiceAssignments()->count());
        $p=$this->save($p,[$this->item($v)],['practice_enabled'=>'1']);
        $this->assertTrue($p->latestVersion->practice_config['required']);
        $this->assertSame(1,$p->latestVersion->practiceAssignments()->count());
    }
    public function test_practice_rejects_protected_and_scoring_fields(): void
    {
        $p=$this->package(); $v=$this->sample();
        $protected=['required'=>false,'practice_config'=>[],'school_id'=>1,'exam_config'=>[],'status'=>'published'];
        $this->actingAs($this->admin)->patchJson($this->url($p),$this->payload($p,[$this->item($v)],$protected))->assertUnprocessable()->assertJsonValidationErrors(array_keys($protected));
        $this->patchJson($this->url($p),$this->payload($p,[$this->item($v,2)]))->assertUnprocessable()->assertJsonValidationErrors('items.0.weight_points');
        $this->patchJson($this->url($p),$this->payload($p,[$this->item($v)+['position'=>3]]))->assertUnprocessable()->assertJsonValidationErrors('items.0');
    }
    public function test_catalog_excludes_main_questions_and_does_not_expose_keys(): void
    {
        $p=$this->package(); $a=$this->sample(); $b=$this->sample(); $p=$this->main($p,[$this->item($a)]);
        $data=$this->catalog($p); $this->assertSame(1,$data['total']); $this->assertSame((string)$b->id,$data['items'][0]['version_id']);
        foreach(['scoring_config','response_config','options','rich_content','correct_option_keys'] as $key) $this->assertArrayNotHasKey($key,$data['items'][0]);
    }
    public function test_main_catalog_excludes_practice_questions(): void
    {
        $p=$this->package(); $a=$this->sample(); $b=$this->sample(); $p=$this->save($p,[$this->item($a)]);
        $data=$this->catalog($p,[],false); $this->assertSame(1,$data['total']); $this->assertSame((string)$b->id,$data['items'][0]['version_id']);
    }
    public function test_catalog_filters_random_selection_and_excludes_existing_main_identity(): void
    {
        $p=$this->package(); $q=$this->question(title:'Aljabar A'); $v=$this->version($q); $p=$this->main($p,[$this->item($v)]);
        $this->revise($q); $this->publish($q);
        $b=$this->question(title:'Aljabar B'); $c=$this->question(title:'Aljabar C'); $this->question('essay','Aljabar esai');
        $data=$this->catalog($p,['q'=>'Aljabar','type'=>'single_choice','random_count'=>5,'exclude'=>[$b->id]]);
        $this->assertCount(1,$data['items']); $this->assertSame((string)$c->id,$data['items'][0]['question_id']);
        $this->assertSame([], $this->rows($p));
    }
    public function test_practice_rejects_main_question_even_when_version_is_different(): void
    {
        $p=$this->package(); $q=$this->question(); $a=$this->version($q); $p=$this->main($p,[$this->item($a)]);
        $this->revise($q); $b=$this->publish($q); $this->actingAs($this->admin);
        foreach([$a,$b] as $v) $this->patchJson($this->url($p),$this->payload($p,[$this->item($v)]))->assertUnprocessable()->assertJsonValidationErrors('selection');
    }
    public function test_main_save_rejects_practice_question_even_when_version_is_different(): void
    {
        $p=$this->package(); $q=$this->question(); $a=$this->version($q); $p=$this->save($p,[$this->item($a)]);
        $this->revise($q); $b=$this->publish($q);
        foreach([$a,$b] as $v) $this->patchJson(route('admin.exam-packages.questions.update',$p->id),$this->ref($p)+['selection'=>json_encode([$this->item($v)])])->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertDatabaseCount('exam_version_questions',0);
    }
    public function test_duplicate_versions_and_duplicate_identities_are_rejected(): void
    {
        $p=$this->package(); $q=$this->question(); $a=$this->version($q); $this->revise($q); $b=$this->publish($q);
        $this->actingAs($this->admin)->patchJson($this->url($p),$this->payload($p,[$this->item($a),$this->item($a)]))->assertUnprocessable();
        $this->patchJson($this->url($p),$this->payload($p,[$this->item($a),$this->item($b)]))->assertUnprocessable()->assertJsonValidationErrors('selection');
    }
    public function test_unknown_draft_and_wrong_subject_versions_are_rejected(): void
    {
        $p=$this->package(); $draft=$this->version($this->question(publish:false));
        $subject=app(MasterCatalogService::class)->saveSubject($this->school,['code'=>'BIN','name'=>'Bahasa Indonesia','is_active'=>true]);
        $wrong=$this->version($this->question(subject:$subject->id)); $this->actingAs($this->admin);
        foreach([$draft->id,$wrong->id,999999] as $id) $this->patchJson($this->url($p),$this->payload($p,[['version_id'=>$id,'weight_points'=>1]]))->assertUnprocessable()->assertJsonValidationErrors('selection');
    }
    public function test_practice_keeps_pinned_historical_version_until_explicit_replacement(): void
    {
        $p=$this->package(); $q=$this->question(); $a=$this->version($q); $p=$this->save($p,[$this->item($a)]);
        $this->revise($q); $b=$this->publish($q);
        $this->assertSame([[(int)$a->id,1]],$this->rows($p));
        $this->assertSame((string)$b->id,$this->catalog($p)['items'][0]['version_id']);
        $p=$this->save($p,[$this->item($b)]); $this->assertSame([[(int)$b->id,1]],$this->rows($p));
    }
    public function test_reorder_and_remove_preserve_contiguous_positions(): void
    {
        $p=$this->package(); $a=$this->sample(); $b=$this->sample(); $c=$this->sample(); $p=$this->save($p,[$this->item($a),$this->item($b),$this->item($c)]);
        $p=$this->save($p,[$this->item($c),$this->item($a)]); $this->assertSame([[(int)$c->id,1],[(int)$a->id,2]],$this->rows($p));
        $this->assertDatabaseCount('question_versions',3);
    }
    public function test_stale_practice_revision_conflicts_with_main_and_config_changes(): void
    {
        $p=$this->package(); $a=$this->sample(); $b=$this->sample(); $stale=$this->payload($p,[$this->item($b)]);
        $p=$this->main($p,[$this->item($a)]); $this->actingAs($this->admin)->patchJson($this->url($p),$stale)->assertStatus(409);
        $stale=$this->payload($p,[$this->item($b)]); $p=$this->config->save($this->admin,$p->id,$this->configPayload($p,['duration_minutes'=>120]));
        $this->patchJson($this->url($p),$stale)->assertStatus(409); $this->assertSame([], $this->rows($p));
    }
    public function test_stale_main_and_practice_tabs_cannot_overwrite_after_practice_save(): void
    {
        $p=$this->package(); $a=$this->sample(); $b=$this->sample(); $stale=$this->payload($p,[$this->item($b)]); $main=$this->ref($p)+['selection'=>json_encode([$this->item($b)])];
        $p=$this->save($p,[$this->item($a)]); $this->patchJson($this->url($p),$stale)->assertStatus(409);
        $this->patchJson(route('admin.exam-packages.questions.update',$p->id),$main)->assertStatus(409);
        $this->assertSame([[(int)$a->id,1]],$this->rows($p));
    }
    public function test_published_package_and_wrong_version_cannot_change_practice(): void
    {
        $p=$this->package(); $v=$this->sample(); $p=$this->save($p,[$this->item($v)]);
        $this->patchJson($this->url($p),$this->payload($p,[$this->item($v)],['version_id'=>999999]))->assertStatus(409);
        DB::table('exam_versions')->where('id',$p->latestVersion->id)->update(['status'=>'published','published_at'=>now()]);
        $this->patchJson($this->url($p),$this->payload($p,[$this->item($v)]))->assertStatus(409);
        $this->get($this->url($p,'edit'))->assertOk()->assertDontSee('Simpan Pengaturan Latihan');
    }
    public function test_invalid_replacement_preserves_configuration_rows_and_revision(): void
    {
        $p=$this->package(); $v=$this->sample(); $p=$this->save($p,[$this->item($v)]); $before=$p->latestVersion->getRawOriginal(); $rows=$this->rows($p);
        $this->patchJson($this->url($p),$this->payload($p,[['version_id'=>999999,'weight_points'=>1]],['duration_minutes'=>10]))->assertUnprocessable();
        $this->assertSame($before,$p->latestVersion()->firstOrFail()->getRawOriginal()); $this->assertSame($rows,$this->rows($p));
    }
    public function test_transaction_rolls_back_practice_rows_and_settings_after_version_save_failure(): void
    {
        $p=$this->package(); $a=$this->sample(); $b=$this->sample(); $p=$this->save($p,[$this->item($a)]); $before=$p->latestVersion->getRawOriginal(); $rows=$this->rows($p);
        ExamVersion::updating(fn()=>throw new \RuntimeException('Injected practice failure'));
        try { app(ExamPracticeService::class)->save($this->admin,$p->id,$this->payload($p,[$this->item($b)],['duration_minutes'=>10])); $this->fail('Injected failure was not triggered'); }
        catch(\RuntimeException $e){ $this->assertSame('Injected practice failure',$e->getMessage()); }
        $this->assertSame($rows,$this->rows($p)); $this->assertSame($before,$p->latestVersion()->firstOrFail()->getRawOriginal());
    }
    public function test_cross_school_package_question_and_database_reference_are_blocked(): void
    {
        $p=$this->package(); $school=School::factory()->create(); $other=User::factory()->for($school)->admin()->create();
        $context=$this->academic($school); $foreign=$this->package(true,[],$other,$context); $v=$this->version($this->question(actor:$other,subject:$context[0]));
        $this->actingAs($this->admin)->getJson($this->url($foreign,'catalog'))->assertNotFound();
        $this->patchJson($this->url($foreign),$this->payload($foreign,[$this->item($v)]))->assertNotFound();
        $this->patchJson($this->url($p),$this->payload($p,[$this->item($v)]))->assertUnprocessable();
        $this->expectException(QueryException::class);
        DB::table('exam_version_practice_questions')->insert(['school_id'=>$this->school->id,'exam_version_id'=>$p->latestVersion->id,'question_version_id'=>$v->id,'position'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function test_teacher_and_student_cannot_access_practice_admin_routes(): void
    {
        $p=$this->package(); $v=$this->sample();
        foreach([User::factory()->for($this->school)->teacher()->create(),User::factory()->for($this->school)->student()->create()] as $user){
            $this->actingAs($user)->getJson($this->url($p,'catalog'))->assertForbidden();
            $this->getJson($this->url($p,'edit'))->assertForbidden();
            $this->patchJson($this->url($p),$this->payload($p,[$this->item($v)]))->assertForbidden();
        }
    }
}