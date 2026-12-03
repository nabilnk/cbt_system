<?php

namespace Tests\Feature;

use App\Models\{ExamPackage, ExamVersion, Question, QuestionVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService, ExamQuestionService};
use App\Services\Questions\{QuestionBankService, ObjectiveQuestionService, WrittenQuestionService, QuestionPublicationService, DraftRevision, QuestionCreditService};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Route, Storage};
use Tests\TestCase;

class ExamQuestionAssignmentTest extends TestCase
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
    private function payload(ExamPackage $p, array $items): array
    { return $this->ref($p)+['selection'=>json_encode($items, JSON_THROW_ON_ERROR)]; }
    private function item(QuestionVersion $v, int $points = 1): array
    { return ['version_id'=>(string)$v->id,'weight_points'=>$points]; }
    private function url(ExamPackage $p, string $action='update'): string
    { return route('admin.exam-packages.questions.'.$action,$p->id); }
    private function save(ExamPackage $p, array $items): ExamPackage
    {
        $this->actingAs($this->admin)->patch($this->url($p),$this->payload($p,$items))
            ->assertRedirect($this->url($p,'edit'))->assertSessionHasNoErrors();
        return $p->fresh('latestVersion');
    }
    private function rows(ExamPackage $p): array
    { return $p->latestVersion()->firstOrFail()->questionAssignments()->get()->map(fn($r)=>[(int)$r->question_version_id,$r->position,$r->weight_points])->all(); }
    private function catalog(ExamPackage $p, array $filter=[]): array
    { return $this->actingAs($this->admin)->getJson($this->url($p,'catalog').'?'.http_build_query($filter))->assertOk()->json(); }
    private function weights(): array
    { return ['single_choice'=>50,'multiple_choice'=>50,'categorical'=>0,'matching'=>0,'short_answer'=>0,'essay'=>0]; }

    // 01
    public function test_routes_and_empty_configured_editor(): void
    {
        $p=$this->package();
        foreach(['edit','update','catalog'] as $name) $this->assertTrue(Route::has('admin.exam-packages.questions.'.$name));
        $this->actingAs($this->admin)->get($this->url($p,'edit'))->assertOk()->assertSee('Daftar Soal')->assertSee('Bank Soal Publikasi');
        $this->get(route('admin.exam-packages.edit',$p->id))->assertOk()->assertSee('Kelola Daftar Soal');
        $this->assertSame([], $this->rows($p));
        $this->assertSame(0,$this->catalog($p)['total']);
    }

    // 02
    public function test_unconfigured_package_requires_configuration_before_assignment(): void
    {
        $p=$this->package(false); $v=$this->version($this->question());
        $this->actingAs($this->admin)->get($this->url($p,'edit'))->assertOk()->assertDontSee('Simpan Daftar Soal');
        $this->patchJson($this->url($p),$this->payload($p,[$this->item($v)]))->assertUnprocessable()->assertJsonValidationErrors('selection');
        $this->assertSame([], $this->rows($p));
    }

    // 03
    public function test_catalog_excludes_draft_and_other_subject_and_never_returns_keys(): void
    {
        $p=$this->package(); $v=$this->version($this->question());
        $this->question(publish:false);
        $other=app(MasterCatalogService::class)->saveSubject($this->school,['code'=>'BIN','name'=>'Bahasa Indonesia','is_active'=>true]);
        $this->question(subject:$other->id);
        $data=$this->catalog($p);
        $this->assertSame(1,$data['total']);
        $this->assertSame((string)$v->id,$data['items'][0]['version_id']);
        foreach(['scoring_config','response_config','options','rich_content','correct_option_keys'] as $key) $this->assertArrayNotHasKey($key,$data['items'][0]);
    }

    // 04
    public function test_catalog_filters_title_competency_and_type(): void
    {
        $p=$this->package(); $this->question(title:'Aljabar linear'); $this->question('essay','Esai geometri');
        $this->assertSame(1,$this->catalog($p,['q'=>'Aljabar'])['total']);
        $this->assertSame(2,$this->catalog($p,['q'=>'Kompetensi'])['total']);
        $this->assertSame(1,$this->catalog($p,['type'=>'essay'])['total']);
        $this->assertSame(0,$this->catalog($p,['type'=>'essay','q'=>'Aljabar'])['total']);
        $this->getJson($this->url($p,'catalog').'?type=unknown')->assertUnprocessable();
        for ($i=1;$i<=24;$i++) $this->question(title:'Tambahan '.$i);
        $first=$this->catalog($p,['page'=>1]); $second=$this->catalog($p,['page'=>2]);
        $this->assertSame(26,$first['total']); $this->assertSame(2,$first['last_page']);
        $this->assertCount(25,$first['items']); $this->assertCount(1,$second['items']);
        $this->assertNotContains($second['items'][0]['version_id'],array_column($first['items'],'version_id'));
    }

    // 05
    public function test_catalog_uses_latest_published_even_with_newer_draft(): void
    {
        $p=$this->package(); $q=$this->question(); $v1=$this->version($q); $v2=$this->revise($q);
        $this->assertSame((string)$v1->id,$this->catalog($p)['items'][0]['version_id']);
        $this->publish($q);
        $data=$this->catalog($p);
        $this->assertSame(1,$data['total']); $this->assertSame((string)$v2->id,$data['items'][0]['version_id']);
    }

    // 06
    public function test_random_selection_respects_filter_excludes_selected_and_does_not_write(): void
    {
        $p=$this->package(); $a=$this->question(title:'Aljabar A'); $b=$this->question(title:'Aljabar B');
        $this->question('essay','Aljabar esai'); $this->question(title:'Geometri');
        $data=$this->catalog($p,['q'=>'Aljabar','type'=>'single_choice','random_count'=>5,'exclude'=>[$a->id]]);
        $this->assertCount(1,$data['items']); $this->assertSame((string)$b->id,$data['items'][0]['question_id']);
        $this->assertSame([], $this->rows($p));
    }

    // 07
    public function test_all_six_types_are_assigned_with_version_ids_and_preserve_scoring(): void
    {
        $p=$this->package(); $items=[]; $versions=[]; $before=[];
        foreach(['single_choice','multiple_choice','categorical','matching','short_answer','essay'] as $type) {
            $v=$this->version($this->question($type)); $versions[]=$v; $items[]=$this->item($v); $before[]=$v->getRawOriginal();
        }
        $p=$this->save($p,$items);
        $this->assertCount(6,$this->rows($p));
        $this->assertSame(array_map(fn($v)=>(int)$v->id,$versions),array_column($this->rows($p),0));
        $this->assertSame(range(1,6),array_column($this->rows($p),1));
        $this->assertSame($before,array_map(fn($v)=>$v->fresh()->getRawOriginal(),$versions));
        $credit=app(QuestionCreditService::class);
        $this->assertSame(1.0,$credit->credit($versions[0],['item_01']));
        $this->assertSame(1.0,$credit->credit($versions[4],'EMPAT'));
        $this->assertNull($credit->credit($versions[5],'Jawaban'));
        $this->get($this->url($p,'edit'))->assertOk()->assertViewHas('selected',fn($rows)=>count($rows)===6);
    }

    // 08
    public function test_reorder_replace_and_clear_keep_exam_version_and_advance_revision(): void
    {
        $p=$this->package(); $a=$this->version($this->question()); $b=$this->version($this->question('essay'));
        $id=$p->latestVersion->id; $rev=$p->latestVersion->draft_revision;
        $p=$this->save($p,[$this->item($a),$this->item($b)]);
        $p=$this->save($p,[$this->item($b),$this->item($a)]);
        $this->assertSame([(int)$b->id,(int)$a->id],array_column($this->rows($p),0));
        $p=$this->save($p,[$this->item($b)]); $p=$this->save($p,[]);
        $this->assertSame([], $this->rows($p)); $this->assertEquals($id,$p->latestVersion->id);
        $this->assertSame($rev+4,$p->latestVersion->draft_revision); $this->assertSame(1,$p->versions()->count());
    }

    // 09
    public function test_individual_weights_are_relative_points_and_survive_mode_change(): void
    {
        $p=$this->package(true,['weight_mode'=>'per_question']); $a=$this->version($this->question()); $b=$this->version($this->question());
        $p=$this->save($p,[$this->item($a,2),$this->item($b,7)]);
        $this->assertSame([2,7],array_column($this->rows($p),2));
        $p=$this->config->save($this->admin,$p->id,$this->configPayload($p,['weight_mode'=>'equal']));
        $this->assertSame([2,7],array_column($this->rows($p),2));
        $p=$this->config->save($this->admin,$p->id,$this->configPayload($p,['weight_mode'=>'per_question']));
        $this->get($this->url($p,'edit'))->assertOk()->assertViewHas('weightMode','per_question');
    }

    // 10
    public function test_invalid_weights_are_rejected(): void
    {
        $p=$this->package(); $v=$this->version($this->question()); $this->actingAs($this->admin);
        foreach([0,-1,1001,1.5,'bad',null] as $points) {
            $this->patchJson($this->url($p),$this->payload($p,[['version_id'=>$v->id,'weight_points'=>$points]]))->assertUnprocessable()->assertJsonValidationErrors('items.0.weight_points');
        }
        $this->assertSame([], $this->rows($p));
    }

    // 11
    public function test_invalid_json_shape_and_protected_fields_are_rejected(): void
    {
        $p=$this->package(); $this->actingAs($this->admin);
        foreach(['{','{}','null','"text"','[1]','[[]]'] as $raw) {
            $this->patchJson($this->url($p),$this->ref($p)+['selection'=>$raw])->assertUnprocessable();
        }
        $this->patchJson($this->url($p),$this->payload($p,[])+['school_id'=>1,'status'=>'published','exam_config'=>[]])->assertUnprocessable()->assertJsonValidationErrors(['school_id','status','exam_config']);
    }

    // 12
    public function test_nested_payload_cannot_set_position_or_question_identity(): void
    {
        $p=$this->package(); $v=$this->version($this->question());
        $this->actingAs($this->admin)->patchJson($this->url($p),$this->payload($p,[$this->item($v)+['position'=>99,'question_id'=>999]]))->assertUnprocessable()->assertJsonValidationErrors('items.0');
    }

    // 13
    public function test_duplicate_version_and_distinct_versions_of_same_question_are_rejected(): void
    {
        $p=$this->package(); $q=$this->question(); $v1=$this->version($q); $this->revise($q); $v2=$this->publish($q);
        $this->actingAs($this->admin)->patchJson($this->url($p),$this->payload($p,[$this->item($v1),$this->item($v1)]))->assertUnprocessable();
        $this->patchJson($this->url($p),$this->payload($p,[$this->item($v1),$this->item($v2)]))->assertUnprocessable()->assertJsonValidationErrors('selection');
    }

    // 14
    public function test_selection_limit_rejects_more_than_200_rows(): void
    {
        $p=$this->package(); $items=[];
        for($i=1;$i<=201;$i++) $items[]=['version_id'=>$i,'weight_points'=>1];
        $this->actingAs($this->admin)->patchJson($this->url($p),$this->payload($p,$items))->assertUnprocessable()->assertJsonValidationErrors('selection');
    }

    // 15
    public function test_draft_unknown_and_wrong_subject_versions_are_rejected(): void
    {
        $p=$this->package(); $draft=$this->version($this->question(publish:false));
        $other=app(MasterCatalogService::class)->saveSubject($this->school,['code'=>'BIN','name'=>'Bahasa Indonesia','is_active'=>true]);
        $wrong=$this->version($this->question(subject:$other->id));
        $this->actingAs($this->admin);
        foreach([$draft->id,$wrong->id,999999] as $id) $this->patchJson($this->url($p),$this->payload($p,[['version_id'=>$id,'weight_points'=>1]]))->assertUnprocessable()->assertJsonValidationErrors('selection');
    }

    // 16
    public function test_pinned_version_survives_new_publication_and_can_be_explicitly_replaced(): void
    {
        $p=$this->package(); $q=$this->question(); $v1=$this->version($q); $p=$this->save($p,[$this->item($v1,3)]);
        $this->revise($q); $v2=$this->publish($q);
        $this->assertSame([[(int)$v1->id,1,3]],$this->rows($p));
        $this->get($this->url($p,'edit'))->assertOk()->assertViewHas('selected',fn($rows)=>$rows[0]['version_id']===(string)$v1->id);
        $p=$this->save($p,[$this->item($v1,3)]); $p=$this->save($p,[$this->item($v2,4)]);
        $this->assertSame([[(int)$v2->id,1,4]],$this->rows($p));
    }

    // 17
    public function test_type_weight_composition_warnings_are_recomputed(): void
    {
        $p=$this->package(true,['weight_mode'=>'by_type','type_weights'=>$this->weights()]);
        $a=$this->version($this->question()); $b=$this->version($this->question('multiple_choice')); $c=$this->version($this->question('essay'));
        $p=$this->save($p,[$this->item($a),$this->item($c)]);
        $this->get($this->url($p,'edit'))->assertOk()->assertViewHas('issues',fn($issues)=>count($issues)===2);
        $p=$this->save($p,[$this->item($a),$this->item($b)]);
        $this->get($this->url($p,'edit'))->assertOk()->assertViewHas('issues',[]);
    }

    // 18
    public function test_response_based_selection_does_not_change_scoring_configuration(): void
    {
        $p=$this->package(true); $payload=$this->configPayload($p,['scoring_mode'=>'response_based']); unset($payload['weight_mode']);
        $p=$this->config->save($this->admin,$p->id,$payload); $before=$p->latestVersion->exam_config;
        $p=$this->save($p,[$this->item($this->version($this->question()),2)]);
        $this->assertSame($before,$p->latestVersion->exam_config);
        $this->assertNull($p->latestVersion->exam_config['weight_mode']);
    }

    // 19
    public function test_stale_assignment_conflicts_with_configuration_and_other_assignments(): void
    {
        $p=$this->package(); $v=$this->version($this->question()); $stale=$this->payload($p,[$this->item($v)]);
        $p=$this->config->save($this->admin,$p->id,$this->configPayload($p,['duration_minutes'=>120]));
        $this->actingAs($this->admin)->patchJson($this->url($p),$stale)->assertStatus(409);
        $stale=$this->payload($p,[]); $p=$this->save($p,[$this->item($v)]);
        $this->patchJson($this->url($p),$stale)->assertStatus(409);
        $this->assertCount(1,$this->rows($p));
    }

    // 20
    public function test_wrong_exam_version_and_published_exam_version_cannot_be_mutated(): void
    {
        $p=$this->package(); $v=$this->version($this->question());
        $this->actingAs($this->admin)->patchJson($this->url($p),array_replace($this->payload($p,[$this->item($v)]),['version_id'=>999999]))->assertStatus(409);
        DB::table('exam_versions')->where('id',$p->latestVersion->id)->update(['status'=>'published','published_at'=>now()]);
        $this->patchJson($this->url($p),$this->payload($p,[$this->item($v)]))->assertStatus(409);
        $this->get($this->url($p,'edit'))->assertOk()->assertDontSee('Simpan Daftar Soal');
    }

    // 21
    public function test_invalid_replacement_preserves_all_existing_rows_and_revision(): void
    {
        $p=$this->package(); $v=$this->version($this->question()); $p=$this->save($p,[$this->item($v,5)]);
        $before=$p->latestVersion->getRawOriginal(); $rows=$this->rows($p);
        $this->patchJson($this->url($p),$this->payload($p,[['version_id'=>999999,'weight_points'=>1]]))->assertUnprocessable();
        $this->assertSame($rows,$this->rows($p)); $this->assertSame($before,$p->latestVersion()->firstOrFail()->getRawOriginal());
    }

    // 22
    public function test_transaction_rolls_back_selection_after_version_save_failure(): void
    {
        $p=$this->package(); $a=$this->version($this->question()); $b=$this->version($this->question());
        $p=$this->save($p,[$this->item($a,2)]); $before=$this->rows($p); $rev=$p->latestVersion->draft_revision;
        ExamVersion::updating(fn()=>throw new \RuntimeException('Injected assignment failure'));
        try {
            app(ExamQuestionService::class)->save($this->admin,$p->id,$this->payload($p,[$this->item($b,9)]));
            $this->fail('Injected failure was not triggered');
        } catch (\RuntimeException $e) { $this->assertSame('Injected assignment failure',$e->getMessage()); }
        $this->assertSame($before,$this->rows($p)); $this->assertSame($rev,$p->latestVersion()->firstOrFail()->draft_revision);
    }

    // 23
    public function test_cross_school_package_catalog_and_question_ids_are_blocked(): void
    {
        $p=$this->package(); $school=School::factory()->create(); $other=User::factory()->for($school)->admin()->create();
        $context=$this->academic($school); $foreign=$this->package(true,[],$other,$context);
        $v=$this->version($this->question(actor:$other,subject:$context[0]));
        $this->assertSame(0,$this->catalog($p)['total']);
        $this->getJson($this->url($foreign,'catalog'))->assertNotFound();
        $this->patchJson($this->url($foreign),$this->payload($foreign,[]))->assertNotFound();
        $this->patchJson($this->url($p),$this->payload($p,[$this->item($v)]))->assertUnprocessable();
    }

    // 24
    public function test_teacher_and_student_cannot_access_admin_assignment_routes(): void
    {
        $p=$this->package();
        foreach([User::factory()->for($this->school)->teacher()->create(),User::factory()->for($this->school)->student()->create()] as $user) {
            $this->actingAs($user)->getJson($this->url($p,'catalog'))->assertForbidden();
            $this->getJson($this->url($p,'edit'))->assertForbidden();
            $this->patchJson($this->url($p),$this->payload($p,[]))->assertForbidden();
        }
    }

    // 25
    public function test_database_rejects_cross_school_question_version_reference(): void
    {
        $p=$this->package(); $school=School::factory()->create(); $other=User::factory()->for($school)->admin()->create();
        $context=$this->academic($school); $v=$this->version($this->question(actor:$other,subject:$context[0]));
        $this->expectException(QueryException::class);
        DB::table('exam_version_questions')->insert(['school_id'=>$this->school->id,'exam_version_id'=>$p->latestVersion->id,
            'question_version_id'=>$v->id,'position'=>1,'weight_points'=>1,'created_at'=>now(),'updated_at'=>now()]);
    }
}