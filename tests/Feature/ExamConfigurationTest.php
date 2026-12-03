<?php

namespace Tests\Feature;

use App\Models\{ExamPeriod, ExamPackage, ExamVersion, School, SchoolClass, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService};
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Route};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class ExamConfigurationTest extends TestCase
{
    use RefreshDatabase;
    private School $school;
    private User $admin;
    private ExamFoundationService $exams;
    private int $yearId;
    private int $semesterId;
    private int $subjectId;
    private int $classId;
    private ExamConfigurationService $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->school = School::factory()->create();
        $this->admin = User::factory()->for($this->school)->admin()->create();
        config(['cbt.school_code'=>$this->school->code]);
        $this->exams = app(ExamFoundationService::class);
        [$this->yearId,$this->semesterId,$this->subjectId] = $this->academic($this->school);
        $this->config = app(ExamConfigurationService::class);
        $this->classId = $this->makeClass($this->school, $this->yearId, 'A')->id;
    }

    private function academic(School $school): array
    {
        $calendar = app(AcademicCalendarService::class);
        $year = $calendar->saveYear($school,['starts_on'=>'2026-07-01','ends_on'=>'2027-06-30']);
        $semester = $calendar->saveSemester($school,$year->id,['number'=>1,'starts_on'=>'2026-07-01','ends_on'=>'2026-12-31']);
        $calendar->activateYear($school,$year->id);
        $calendar->activateSemester($school,$year->id,$semester->id);
        $subject = app(MasterCatalogService::class)->saveSubject($school,['code'=>'MTK','name'=>'Matematika','is_active'=>true]);
        return [$year->id,$semester->id,$subject->id];
    }

    private function pd(array $extra = []): array
    {
        return array_replace(['semester_id'=>$this->semesterId,'code'=>'PAS-01','name'=>'Penilaian Akhir Semester','starts_on'=>'2026-12-01','ends_on'=>'2026-12-15'],$extra);
    }
    private function period(array $extra = []): ExamPeriod
    { return $this->exams->createPeriod($this->admin,$this->pd($extra)); }
    private function pu(ExamPeriod $p,array $extra = []): array
    { return array_replace(['revision'=>$p->revision,'name'=>$p->name,'starts_on'=>$p->starts_on->format('Y-m-d'),'ends_on'=>$p->ends_on->format('Y-m-d')],$extra); }
    private function ed(ExamPeriod $p,array $extra = []): array
    { return array_replace(['exam_period_id'=>$p->id,'subject_id'=>$this->subjectId,'title'=>'PAS Matematika','description'=>'Ujian semester ganjil.'],$extra); }
    private function package(ExamPeriod $p,array $extra = []): ExamPackage
    { return $this->exams->createPackage($this->admin,$this->ed($p,$extra)); }
    private function eu(ExamPackage $p,array $extra = []): array
    {
        $v=$p->latestVersion;
        return array_replace(['version_id'=>$v->id,'draft_revision'=>$v->draft_revision,'title'=>$v->title,'description'=>$v->description],$extra);
    }
    private function foreignContext(): array
    {
        $school=School::factory()->create();
        $admin=User::factory()->for($school)->admin()->create();
        [$year,$semester,$subject]=$this->academic($school);
        $period=$this->exams->createPeriod($admin,$this->pd(['semester_id'=>$semester]));
        $package=$this->exams->createPackage($admin,$this->ed($period,['subject_id'=>$subject]));
        return [$school,$admin,$semester,$subject,$period,$package];
    }


    private function makeClass(School $school, int $year, string $name): SchoolClass
    {
        return app(MasterCatalogService::class)->saveSchoolClass($school, [
            'academic_year_id'=>$year, 'grade'=>10, 'name'=>$name, 'is_active'=>true,
        ]);
    }

    private function payload(ExamPackage $package, array $extra = []): array
    {
        $v = $package->latestVersion;
        return array_replace([
            'version_id'=>$v->id, 'draft_revision'=>$v->draft_revision,
            'class_ids'=>[(string)$this->classId], 'duration_minutes'=>'90',
            'submit_mode'=>'flexible', 'navigation_mode'=>'free',
            'scoring_mode'=>'regular', 'weight_mode'=>'equal',
            'shuffle_questions'=>'0', 'shuffle_answers'=>'1', 'show_result'=>'0',
            'violation_tolerance'=>'2',
        ], $extra);
    }

    private function url(ExamPackage $package, string $action = 'update'): string
    {
        return route('admin.exam-packages.configuration.'.$action, $package->id);
    }

    private function weights(): array
    {
        return ['single_choice'=>40,'multiple_choice'=>20,'categorical'=>10,
            'matching'=>10,'short_answer'=>10,'essay'=>10];
    }

    private function save(ExamPackage $package, ?array $input = null): ExamPackage
    {
        $this->actingAs($this->admin)->patch($this->url($package), $input ?? $this->payload($package))
            ->assertRedirect($this->url($package,'edit'))->assertSessionHasNoErrors();
        return $package->fresh('latestVersion');
    }

    private function snapshot(ExamPackage $package): array
    {
        $v = $package->latestVersion()->firstOrFail();
        return [$v->getRawOriginal(), $v->targetClasses()->pluck('school_classes.id')->map(fn($id)=>(int)$id)->sort()->values()->all()];
    }

    // 01
    public function test_configuration_routes_and_initial_page(): void
    {
        $p=$this->package($this->period());
        $this->assertTrue(Route::has('admin.exam-packages.configuration.edit'));
        $this->assertTrue(Route::has('admin.exam-packages.configuration.update'));
        $this->assertNull($p->latestVersion->exam_config);
        $this->actingAs($this->admin)->get($this->url($p,'edit'))->assertOk()
            ->assertSee('Pengaturan Ujian')->assertSee('Kelas Peserta')->assertSee('10-A');
        $this->get(route('admin.exam-packages.edit',$p->id))->assertOk()->assertSee('Belum dikonfigurasi');
        $this->assertDatabaseCount('exam_version_classes',0);
    }

    // 02
    public function test_configuration_saves_multiple_classes_and_canonical_types(): void
    {
        $p=$this->package($this->period()); $second=$this->makeClass($this->school,$this->yearId,'B');
        $saved=$this->save($p,$this->payload($p,['class_ids'=>[(string)$second->id,(string)$this->classId]]));
        $v=$saved->latestVersion; $c=$v->exam_config;
        $this->assertSame(1,$c['schema_version']); $this->assertSame(90,$c['duration_minutes']);
        $this->assertFalse($c['shuffle_questions']); $this->assertTrue($c['shuffle_answers']);
        $this->assertFalse($c['show_result']); $this->assertSame(2,$c['violation_tolerance']);
        $this->assertTrue($c['fullscreen_required']); $this->assertTrue($c['single_active_device']); $this->assertTrue($c['desktop_only']);
        $this->assertSame($p->latestVersion->id,$v->id); $this->assertSame(1,$v->draft_revision);
        $this->assertEqualsCanonicalizing([$this->classId,$second->id],$v->targetClasses()->pluck('school_classes.id')->all());
        $this->get($this->url($p,'edit'))->assertOk()->assertViewHas('selectedIds',fn($ids)=>count($ids)===2);
        $this->get(route('admin.exam-packages.edit',$p->id))->assertOk()->assertSee('Pengaturan tersimpan');
    }

    // 03
    public function test_class_replacement_does_not_create_new_version(): void
    {
        $p=$this->save($this->package($this->period())); $second=$this->makeClass($this->school,$this->yearId,'B');
        $updated=$this->save($p,$this->payload($p,['class_ids'=>[$second->id]]));
        $this->assertSame($p->latestVersion->id,$updated->latestVersion->id);
        $this->assertSame(2,$updated->latestVersion->draft_revision);
        $this->assertDatabaseCount('exam_version_classes',1);
        $this->assertDatabaseHas('exam_version_classes',['exam_version_id'=>$updated->latestVersion->id,'school_class_id'=>$second->id]);
        $this->assertSame(1,$updated->versions()->count());
    }

    // 04
    public function test_invalid_class_lists_are_rejected(): void
    {
        $p=$this->package($this->period()); $this->actingAs($this->admin);
        foreach ([[], [2=>$this->classId], range(1,101)] as $list) {
            $this->patchJson($this->url($p),$this->payload($p,['class_ids'=>$list]))->assertUnprocessable()->assertJsonValidationErrors('class_ids');
        }
        $this->patchJson($this->url($p),$this->payload($p,['class_ids'=>[$this->classId,$this->classId]]))->assertUnprocessable()->assertJsonValidationErrors('class_ids.0');
        $this->patchJson($this->url($p),$this->payload($p,['class_ids'=>[0]]))->assertUnprocessable()->assertJsonValidationErrors('class_ids.0');
        $this->patchJson($this->url($p),$this->payload($p,['class_ids'=>[999999]]))->assertUnprocessable()->assertJsonValidationErrors('class_ids');
    }

    // 05
    public function test_inactive_class_is_rejected(): void
    {
        $p=$this->package($this->period()); DB::table('school_classes')->where('id',$this->classId)->update(['is_active'=>false]);
        $this->actingAs($this->admin)->patchJson($this->url($p),$this->payload($p))->assertUnprocessable()->assertJsonValidationErrors('class_ids');
    }

    // 06
    public function test_class_from_different_year_is_rejected_and_hidden(): void
    {
        $year=app(AcademicCalendarService::class)->saveYear($this->school,['starts_on'=>'2027-07-01','ends_on'=>'2028-06-30']);
        $other=$this->makeClass($this->school,$year->id,'Z'); $p=$this->package($this->period());
        $this->actingAs($this->admin)->get($this->url($p,'edit'))->assertOk()->assertDontSee('10-Z');
        $this->patchJson($this->url($p),$this->payload($p,['class_ids'=>[$other->id]]))->assertUnprocessable()->assertJsonValidationErrors('class_ids');
    }

    // 07
    public function test_class_from_other_school_is_rejected_and_hidden(): void
    {
        $other=School::factory()->create(); [$year]=$this->academic($other); $class=$this->makeClass($other,$year,'Z');
        $p=$this->package($this->period()); $this->actingAs($this->admin)->get($this->url($p,'edit'))->assertOk()->assertDontSee('10-Z');
        $this->patchJson($this->url($p),$this->payload($p,['class_ids'=>[$class->id]]))->assertUnprocessable()->assertJsonValidationErrors('class_ids');
    }

    // 08
    public function test_duration_boundaries_and_integer_validation(): void
    {
        $p=$this->package($this->period()); $this->actingAs($this->admin);
        foreach ([0,481,1.5,'abc'] as $duration) {
            $this->patchJson($this->url($p),$this->payload($p,['duration_minutes'=>$duration]))->assertUnprocessable()->assertJsonValidationErrors('duration_minutes');
        }
        foreach ([1,480] as $duration) {
            $p=$this->save($p,$this->payload($p,['duration_minutes'=>$duration]));
            $this->assertSame($duration,$p->latestVersion->exam_config['duration_minutes']);
        }
    }

    // 09
    public function test_minimum_submit_time_is_saved_and_validated(): void
    {
        $p=$this->package($this->period()); $this->actingAs($this->admin);
        $this->patchJson($this->url($p),$this->payload($p,['submit_mode'=>'minimum']))->assertUnprocessable()->assertJsonValidationErrors('minimum_submit_minutes');
        foreach ([0,90,91,1.5] as $min) {
            $this->patchJson($this->url($p),$this->payload($p,['submit_mode'=>'minimum','minimum_submit_minutes'=>$min]))->assertUnprocessable()->assertJsonValidationErrors('minimum_submit_minutes');
        }
        $p=$this->save($p,$this->payload($p,['submit_mode'=>'minimum','minimum_submit_minutes'=>30]));
        $this->assertSame(30,$p->latestVersion->exam_config['minimum_submit_minutes']);
    }

    // 10
    public function test_switch_to_flexible_or_blocking_removes_minimum(): void
    {
        $p=$this->package($this->period());
        $p=$this->save($p,$this->payload($p,['submit_mode'=>'minimum','minimum_submit_minutes'=>30]));
        foreach (['flexible','blocking'] as $mode) {
            $this->patchJson($this->url($p),$this->payload($p,['submit_mode'=>$mode,'minimum_submit_minutes'=>30]))->assertUnprocessable()->assertJsonValidationErrors('minimum_submit_minutes');
            $p=$this->save($p,$this->payload($p,['submit_mode'=>$mode]));
            $this->assertSame($mode,$p->latestVersion->exam_config['submit_mode']);
            $this->assertNull($p->latestVersion->exam_config['minimum_submit_minutes']);
        }
    }

    // 11
    public function test_navigation_and_randomization_flags_are_validated_and_persisted(): void
    {
        $p=$this->package($this->period()); $this->actingAs($this->admin);
        $this->patchJson($this->url($p),$this->payload($p,['navigation_mode'=>'invalid','submit_mode'=>'invalid','shuffle_answers'=>'yes','show_result'=>2]))
            ->assertUnprocessable()->assertJsonValidationErrors(['navigation_mode','submit_mode','shuffle_answers','show_result']);
        $p=$this->save($p,$this->payload($p,['navigation_mode'=>'sequential','shuffle_questions'=>'1','shuffle_answers'=>'0','show_result'=>'1']));
        $c=$p->latestVersion->exam_config; $this->assertSame('sequential',$c['navigation_mode']);
        $this->assertTrue($c['shuffle_questions']);$this->assertFalse($c['shuffle_answers']);$this->assertTrue($c['show_result']);
    }

    // 12
    public function test_equal_and_per_question_modes_do_not_accept_type_weights(): void
    {
        $p=$this->package($this->period()); $this->actingAs($this->admin);
        foreach (['equal','per_question'] as $mode) {
            $this->patchJson($this->url($p),$this->payload($p,['weight_mode'=>$mode,'type_weights'=>$this->weights()]))->assertUnprocessable()->assertJsonValidationErrors('type_weights');
            $p=$this->save($p,$this->payload($p,['weight_mode'=>$mode]));
            $this->assertSame($mode,$p->latestVersion->exam_config['weight_mode']);
            $this->assertNull($p->latestVersion->exam_config['type_weights']);
        }
    }

    // 13
    public function test_type_weights_are_saved_with_exact_total(): void
    {
        $p=$this->package($this->period());
        $p=$this->save($p,$this->payload($p,['weight_mode'=>'by_type','type_weights'=>array_map('strval',$this->weights())]));
        $weights=$p->latestVersion->exam_config['type_weights'];
        $this->assertEquals($this->weights(),$weights);$this->assertSame(100,array_sum($weights));
        foreach ($weights as $weight) $this->assertIsInt($weight);
    }

    // 14
    public function test_invalid_type_weight_total_keys_and_values_are_rejected(): void
    {
        $p=$this->package($this->period()); $this->actingAs($this->admin);
        $weights=$this->weights(); $weights['essay']=9;
        $this->patchJson($this->url($p),$this->payload($p,['weight_mode'=>'by_type','type_weights'=>$weights]))->assertUnprocessable()->assertJsonValidationErrors('type_weights');
        $weights=$this->weights(); $weights['unknown']=0;
        $this->patchJson($this->url($p),$this->payload($p,['weight_mode'=>'by_type','type_weights'=>$weights]))->assertUnprocessable()->assertJsonValidationErrors('type_weights');
        $weights=$this->weights(); unset($weights['essay']);
        $this->patchJson($this->url($p),$this->payload($p,['weight_mode'=>'by_type','type_weights'=>$weights]))->assertUnprocessable()->assertJsonValidationErrors('type_weights.essay');
        foreach ([-1,101,10.5] as $value) {
            $weights=$this->weights();$weights['essay']=$value;
            $this->patchJson($this->url($p),$this->payload($p,['weight_mode'=>'by_type','type_weights'=>$weights]))->assertUnprocessable()->assertJsonValidationErrors('type_weights.essay');
        }
    }

    // 15
    public function test_response_based_mode_has_no_manual_weights_or_formula(): void
    {
        $p=$this->package($this->period());
        $p=$this->save($p,$this->payload($p,['weight_mode'=>'by_type','type_weights'=>$this->weights()]));
        $data=$this->payload($p,['scoring_mode'=>'response_based']);
        $this->patchJson($this->url($p),$data)->assertUnprocessable()->assertJsonValidationErrors('weight_mode');
        unset($data['weight_mode']);
        $p=$this->save($p,$data);$c=$p->latestVersion->exam_config;
        $this->assertSame('response_based',$c['scoring_mode']);$this->assertNull($c['weight_mode']);$this->assertNull($c['type_weights']);
        $this->assertArrayNotHasKey('formula',$c);
    }

    // 16
    public function test_security_tolerance_and_fixed_policy_cannot_be_bypassed(): void
    {
        $p=$this->package($this->period()); $this->actingAs($this->admin);
        foreach ([-1,21,1.5] as $tolerance) {
            $this->patchJson($this->url($p),$this->payload($p,['violation_tolerance'=>$tolerance]))->assertUnprocessable()->assertJsonValidationErrors('violation_tolerance');
        }
        $this->patchJson($this->url($p),$this->payload($p,['fullscreen_required'=>false,'desktop_only'=>false,'single_active_device'=>false]))->assertUnprocessable()->assertJsonValidationErrors(['fullscreen_required','desktop_only','single_active_device']);
        foreach ([0,20] as $value) {
            $p=$this->save($p,$this->payload($p,['violation_tolerance'=>$value]));
            $this->assertSame($value,$p->latestVersion->exam_config['violation_tolerance']);
        }
    }

    // 17
    public function test_configuration_and_metadata_reject_protected_fields(): void
    {
        $p=$this->package($this->period());$this->actingAs($this->admin);
        $protected=['school_id'=>999,'status'=>'published','exam_config'=>[],'subject_id'=>999,'created_by'=>999,'published_at'=>now()->toISOString(),'title'=>'Unexpected'];
        $this->patchJson($this->url($p),$this->payload($p,$protected))->assertUnprocessable()->assertJsonValidationErrors(array_keys($protected));
        $this->patchJson(route('admin.exam-packages.update',$p->id),$this->eu($p,['exam_config'=>[],'class_ids'=>[$this->classId]]))->assertUnprocessable()->assertJsonValidationErrors(['exam_config','class_ids']);
    }

    // 18
    public function test_metadata_and_configuration_share_revision_guard(): void
    {
        $p=$this->package($this->period());$oldConfig=$this->payload($p);$oldMetadata=$this->eu($p);
        $p=$this->save($p);$this->patchJson(route('admin.exam-packages.update',$p->id),$oldMetadata)->assertStatus(409);
        $newConfig=$this->payload($p);$this->patch(route('admin.exam-packages.update',$p->id),$this->eu($p,['title'=>'Updated']))->assertSessionHasNoErrors();
        $this->patchJson($this->url($p),$newConfig)->assertStatus(409);$this->patchJson($this->url($p),$oldConfig)->assertStatus(409);
        $this->assertSame('Updated',$p->latestVersion()->firstOrFail()->title);
        $this->assertSame(2,$p->latestVersion()->firstOrFail()->draft_revision);
    }

    // 19
    public function test_missing_or_wrong_version_reference_is_rejected(): void
    {
        $p=$this->package($this->period());$this->actingAs($this->admin);
        $data=$this->payload($p);unset($data['draft_revision']);
        $this->patchJson($this->url($p),$data)->assertUnprocessable()->assertJsonValidationErrors('draft_revision');
        $this->patchJson($this->url($p),$this->payload($p,['version_id'=>999999]))->assertStatus(409);
        $this->assertNull($p->latestVersion()->firstOrFail()->exam_config);
    }

    // 20
    public function test_published_version_is_read_only(): void
    {
        $p=$this->save($this->package($this->period()));
        DB::table('exam_versions')->where('id',$p->latestVersion->id)->update(['status'=>'published','published_at'=>now()]);
        $before=$this->snapshot($p);
        $this->patchJson($this->url($p),$this->payload($p))->assertStatus(409);
        $this->get($this->url($p,'edit'))->assertOk()->assertDontSee('Simpan Pengaturan');
        $this->assertSame($before,$this->snapshot($p));
    }

    // 21
    public function test_inactive_subject_or_archived_period_blocks_configuration(): void
    {
        $period=$this->period();$p=$this->package($period);$this->actingAs($this->admin);
        DB::table('subjects')->where('id',$this->subjectId)->update(['is_active'=>false]);
        $this->patchJson($this->url($p),$this->payload($p))->assertNotFound();
        DB::table('subjects')->where('id',$this->subjectId)->update(['is_active'=>true]);
        DB::table('exam_periods')->where('id',$period->id)->update(['archived_at'=>now()]);
        $this->patchJson($this->url($p),$this->payload($p))->assertStatus(409);
    }

    // 22
    public function test_other_school_packages_and_non_admin_roles_are_blocked(): void
    {
        [$s,$a,$sem,$sub,$period,$foreign]=$this->foreignContext();
        $this->actingAs($this->admin)->get($this->url($foreign,'edit'))->assertNotFound();
        $this->patchJson($this->url($foreign),$this->payload($foreign))->assertNotFound();
        $p=$this->package($this->period());
        foreach ([User::factory()->for($this->school)->teacher()->create(),User::factory()->for($this->school)->student()->create()] as $actor) {
            $this->actingAs($actor)->get($this->url($p,'edit'))->assertForbidden();
            $this->patchJson($this->url($p),$this->payload($p))->assertForbidden();
        }
    }

    // 23
    public function test_invalid_update_preserves_config_classes_and_revision(): void
    {
        $p=$this->save($this->package($this->period()));$before=$this->snapshot($p);
        $this->patchJson($this->url($p),$this->payload($p,['class_ids'=>[999999],'duration_minutes'=>120]))->assertUnprocessable()->assertJsonValidationErrors('class_ids');
        $this->assertSame($before,$this->snapshot($p));
    }

    // 24
    public function test_failure_during_version_save_rolls_back_class_replacement(): void
    {
        $p=$this->save($this->package($this->period()));$before=$this->snapshot($p);$second=$this->makeClass($this->school,$this->yearId,'B');
        ExamVersion::updating(fn () => throw new \RuntimeException('Injected config failure'));
        try {
            $this->config->save($this->admin,$p->id,$this->payload($p,['class_ids'=>[$second->id],'duration_minutes'=>120]));
            $this->fail('Failure ignored.');
        } catch (\RuntimeException $e) { $this->assertSame('Injected config failure',$e->getMessage()); }
        $this->assertSame($before,$this->snapshot($p));
    }

    // 25
    public function test_composite_foreign_key_blocks_cross_school_target(): void
    {
        $other=School::factory()->create();[$year]=$this->academic($other);$class=$this->makeClass($other,$year,'Z');
        $p=$this->package($this->period());
        $this->expectException(QueryException::class);
        DB::table('exam_version_classes')->insert(['school_id'=>$this->school->id,'exam_version_id'=>$p->latestVersion->id,'school_class_id'=>$class->id]);
    }
}