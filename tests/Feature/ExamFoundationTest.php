<?php

namespace Tests\Feature;

use App\Models\{ExamPeriod, ExamPackage, ExamVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\ExamFoundationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Route};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class ExamFoundationTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $admin;
    private ExamFoundationService $exams;
    private int $yearId;
    private int $semesterId;
    private int $subjectId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->school = School::factory()->create();
        $this->admin = User::factory()->for($this->school)->admin()->create();
        config(['cbt.school_code'=>$this->school->code]);
        $this->exams = app(ExamFoundationService::class);
        [$this->yearId,$this->semesterId,$this->subjectId] = $this->academic($this->school);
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

    // 01
    public function test_admin_routes_and_empty_pages(): void
    {
        $this->actingAs($this->admin);
        foreach (['index','create','store','edit','update','archive'] as $action) $this->assertTrue(Route::has('admin.exam-periods.'.$action));
        foreach (['index','create','store','edit','update'] as $action) $this->assertTrue(Route::has('admin.exam-packages.'.$action));
        $this->get(route('admin.exam-periods.index'))->assertOk()->assertSee('Belum ada periode');
        $this->get(route('admin.exam-periods.create'))->assertOk()->assertSee('Tambah Periode Ujian');
        $this->get(route('admin.exam-packages.index'))->assertOk()->assertSee('Belum ada paket ujian');
        $this->get(route('admin.exam-packages.create'))->assertOk()->assertSee('Data belum tersedia');
    }
    // 02
    public function test_period_creation_uses_server_calendar_and_school(): void
    {
        $this->actingAs($this->admin)->post(route('admin.exam-periods.store'),$this->pd(['code'=>'pas-01']))->assertSessionHasNoErrors()->assertRedirect();
        $p=ExamPeriod::sole();
        $this->assertEquals($this->school->id,$p->school_id);
        $this->assertEquals($this->yearId,$p->academic_year_id);
        $this->assertEquals($this->semesterId,$p->semester_id);
        $this->assertEquals($this->admin->id,$p->created_by);
        $this->assertSame('PAS-01',$p->code);
        $this->assertSame(0,$p->revision);
        $this->get(route('admin.exam-periods.edit',$p->id))->assertOk()->assertSee('PAS-01');
    }
    // 03
    public function test_independent_assignment_adds_and_revokes_question_bank_scope_without_package_access(): void
    {
        $teacher = User::factory()->for($this->school)->teacher()->create();
        $period = $this->exams->createPeriod($this->admin, [
            'calendar_mode'=>'independent','code'=>'ASSIGN','name'=>'Seleksi','starts_on'=>'2026-12-01','ends_on'=>'2027-02-01',
        ]);
        $bank = app(\App\Services\Questions\QuestionBankService::class);
        $assignment = ['exam_period_id'=>$period->id,'subject_id'=>$this->subjectId,'is_active'=>true];
        $url = route('admin.teachers.assignments.independent', $teacher);
        $this->assertFalse($bank->availableSubjects($teacher)->whereKey($this->subjectId)->exists());
        $this->actingAs($this->admin)->post($url, $assignment)->assertSessionHasNoErrors();
        $this->assertTrue($bank->availableSubjects($teacher)->whereKey($this->subjectId)->exists());
        $this->actingAs($teacher)->get(route('admin.exam-packages.index'))->assertForbidden();
        $this->actingAs($this->admin)->post($url, array_replace($assignment, ['is_active'=>false]))->assertSessionHasNoErrors();
        $this->assertFalse($bank->availableSubjects($teacher)->whereKey($this->subjectId)->exists());
    }

    public function test_independent_period_keeps_calendar_empty_and_accepts_packages(): void
    {
        $input = ['calendar_mode'=>'independent','code'=>'INT-1','name'=>'Seleksi','starts_on'=>'2026-12-30','ends_on'=>'2027-08-01'];
        $this->actingAs($this->admin)->post(route('admin.exam-periods.store'), $input)->assertSessionHasNoErrors();
        $period = ExamPeriod::sole();
        $this->assertTrue($period->isIndependent());
        $this->assertNull($period->semester_id);
        $this->assertNull($period->academic_year_id);
        $this->get(route('admin.exam-periods.edit', $period))->assertOk()->assertSee('Independen');
        $this->get(route('admin.exam-periods.index'))->assertOk()->assertSee('Independen');
        $package = $this->package($period);
        $this->assertSame($period->id, $package->exam_period_id);
        $this->patch(route('admin.exam-periods.update', $period), $this->pu($period, ['calendar_mode'=>'academic']))
            ->assertSessionHasErrors('calendar_mode');
        $this->post(route('admin.exam-periods.store'), $input)->assertSessionHasErrors('code');
        $this->post(route('admin.exam-periods.store'), $input + ['semester_id'=>$this->semesterId])
            ->assertSessionHasErrors('semester_id');
        $this->assertDatabaseCount('exam_periods', 1);
    }

    public function test_period_dates_must_fit_semester(): void
    {
        $this->actingAs($this->admin);
        foreach ([['starts_on'=>'2026-06-30'],['ends_on'=>'2027-01-01']] as $change) $this->postJson(route('admin.exam-periods.store'),$this->pd($change))->assertUnprocessable()->assertJsonValidationErrors('starts_on');
        $this->assertDatabaseCount('exam_periods',0);
    }
    // 04
    public function test_period_rejects_bad_dates_and_code(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.exam-periods.store'),$this->pd(['starts_on'=>'2026-12-31','ends_on'=>'2026-12-01','code'=>'INVALID CODE']))->assertUnprocessable()->assertJsonValidationErrors(['ends_on','code']);
        $this->postJson(route('admin.exam-periods.store'),$this->pd(['starts_on'=>'2026-11-31']))->assertUnprocessable()->assertJsonValidationErrors('starts_on');
    }
    // 05
    public function test_duplicate_code_is_rejected_case_insensitively(): void
    {
        $this->period();
        $this->actingAs($this->admin)->postJson(route('admin.exam-periods.store'),$this->pd(['code'=>'pas-01']))->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertDatabaseCount('exam_periods',1);
    }
    // 06
    public function test_overlapping_periods_with_distinct_codes_are_allowed(): void
    {
        $this->period();$this->period(['code'=>'TRYOUT-01']);
        $this->assertDatabaseCount('exam_periods',2);
    }
    // 07
    public function test_period_rejects_server_owned_fields(): void
    {
        $this->actingAs($this->admin)->postJson(route('admin.exam-periods.store'),$this->pd(['school_id'=>$this->school->id,'academic_year_id'=>$this->yearId,'created_by'=>$this->admin->id,'archived_at'=>null,'revision'=>0]))->assertUnprocessable()->assertJsonValidationErrors(['school_id','academic_year_id','created_by','archived_at','revision']);
    }
    // 08
    public function test_period_update_advances_revision(): void
    {
        $p=$this->period();
        $this->actingAs($this->admin)->patch(route('admin.exam-periods.update',$p->id),$this->pu($p,['name'=>'Nama Baru','ends_on'=>'2026-12-20']))->assertRedirect()->assertSessionHasNoErrors();
        $p->refresh();$this->assertSame('Nama Baru',$p->name);$this->assertSame(1,$p->revision);$this->assertSame('2026-12-20',$p->ends_on->format('Y-m-d'));
    }
    // 09
    public function test_stale_period_and_missing_revision_are_rejected(): void
    {
        $p=$this->period();$old=$this->pu($p);
        $this->exams->updatePeriod($this->admin,$p->id,$this->pu($p,['name'=>'Terbaru']));
        $this->actingAs($this->admin)->patchJson(route('admin.exam-periods.update',$p->id),$old)->assertStatus(409);
        unset($old['revision']);$this->patchJson(route('admin.exam-periods.update',$p->id),$old)->assertUnprocessable()->assertJsonValidationErrors('revision');
        $this->assertSame('Terbaru',$p->fresh()->name);
    }
    // 10
    public function test_period_identity_cannot_be_reassigned(): void
    {
        $p=$this->period();$this->actingAs($this->admin)->patchJson(route('admin.exam-periods.update',$p->id),$this->pu($p,['semester_id'=>$this->semesterId,'code'=>'NEW']))->assertUnprocessable()->assertJsonValidationErrors(['semester_id','code']);
    }
    // 11
    public function test_empty_period_can_be_archived_with_confirmation(): void
    {
        $p=$this->period();$this->actingAs($this->admin)->patchJson(route('admin.exam-periods.archive',$p->id),['revision'=>0])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->patch(route('admin.exam-periods.archive',$p->id),['revision'=>0,'confirm'=>'1'])->assertRedirect();
        $this->assertTrue($p->fresh()->isArchived());$this->assertSame(1,$p->fresh()->revision);
        $this->get(route('admin.exam-periods.index',['state'=>'archived']))->assertOk()->assertSee('PAS-01');
        $this->get(route('admin.exam-periods.edit',$p->id))->assertOk()->assertDontSee('Simpan Periode');
    }
    // 12
    public function test_archived_period_blocks_updates_and_package_creation(): void
    {
        $p=$this->period();$p=$this->exams->archivePeriod($this->admin,$p->id,['revision'=>0,'confirm'=>true]);
        $this->actingAs($this->admin)->patchJson(route('admin.exam-periods.update',$p->id),$this->pu($p))->assertStatus(409);
        $this->postJson(route('admin.exam-packages.store'),$this->ed($p))->assertStatus(409);
        $this->assertDatabaseCount('exam_packages',0);
    }
    // 13
    public function test_package_creates_exactly_one_draft_version(): void
    {
        $p=$this->period();$this->actingAs($this->admin)->post(route('admin.exam-packages.store'),$this->ed($p))->assertRedirect()->assertSessionHasNoErrors();
        $e=ExamPackage::sole();$v=$e->latestVersion;
        $this->assertEquals($p->id,$e->exam_period_id);$this->assertEquals($this->subjectId,$e->subject_id);$this->assertEquals($this->school->id,$v->school_id);
        $this->assertSame(1,$v->version_number);$this->assertTrue($v->isDraft());$this->assertSame(0,$v->draft_revision);$this->assertSame('PAS Matematika',$v->title);
        $this->assertDatabaseCount('exam_versions',1);$this->get(route('admin.exam-packages.edit',$e->id))->assertOk()->assertSee('PAS Matematika');
    }
    // 14
    public function test_nonempty_period_cannot_be_archived_or_have_dates_changed(): void
    {
        $p=$this->period();$this->package($p);$p->refresh();$this->assertSame(1,$p->revision);
        $this->actingAs($this->admin)->patchJson(route('admin.exam-periods.archive',$p->id),['revision'=>$p->revision,'confirm'=>true])->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->patchJson(route('admin.exam-periods.update',$p->id),$this->pu($p,['ends_on'=>'2026-12-20']))->assertUnprocessable()->assertJsonValidationErrors('starts_on');
        $this->patch(route('admin.exam-periods.update',$p->id),$this->pu($p,['name'=>'Nama Baru']))->assertSessionHasNoErrors()->assertRedirect();
    }
    // 15
    public function test_package_update_preserves_version_and_identity(): void
    {
        $p=$this->period();$e=$this->package($p);$v=$e->latestVersion;
        $this->actingAs($this->admin)->patch(route('admin.exam-packages.update',$e->id),$this->eu($e,['title'=>'Nama Baru','description'=>null]))->assertSessionHasNoErrors()->assertRedirect();
        $v->refresh();$this->assertSame('Nama Baru',$v->title);$this->assertNull($v->description);$this->assertSame(1,$v->draft_revision);$this->assertDatabaseCount('exam_versions',1);
    }
    // 16
    public function test_stale_or_wrong_package_version_is_rejected(): void
    {
        $e=$this->package($this->period());$data=$this->eu($e);
        $this->exams->updatePackage($this->admin,$e->id,$this->eu($e,['title'=>'Terbaru']));
        $this->actingAs($this->admin)->patchJson(route('admin.exam-packages.update',$e->id),$data)->assertStatus(409);
        $this->patchJson(route('admin.exam-packages.update',$e->id),array_replace($data,['version_id'=>999999,'draft_revision'=>1]))->assertStatus(409);
        $this->assertSame('Terbaru',$e->latestVersion()->firstOrFail()->title);
    }
    // 17
    public function test_package_rejects_protected_fields_and_identity_changes(): void
    {
        $p=$this->period();$e=$this->package($p);$this->actingAs($this->admin)->postJson(route('admin.exam-packages.store'),$this->ed($p,['status'=>'published','school_id'=>$this->school->id,'version_number'=>2,'question_ids'=>[]]))->assertUnprocessable()->assertJsonValidationErrors(['status','school_id','version_number','question_ids']);
        $this->patchJson(route('admin.exam-packages.update',$e->id),$this->eu($e,['exam_period_id'=>$p->id,'subject_id'=>$this->subjectId]))->assertUnprocessable()->assertJsonValidationErrors(['exam_period_id','subject_id']);
    }
    // 18
    public function test_published_version_cannot_be_edited(): void
    {
        $e=$this->package($this->period());DB::table('exam_versions')->where('id',$e->latestVersion->id)->update(['status'=>'published','published_at'=>now()]);
        $this->actingAs($this->admin)->patchJson(route('admin.exam-packages.update',$e->id),$this->eu($e))->assertStatus(409);
        $this->get(route('admin.exam-packages.edit',$e->id))->assertOk()->assertDontSee('Simpan Paket');
    }
    // 19
    public function test_inactive_subject_blocks_new_packages_and_edits(): void
    {
        $p=$this->period();$e=$this->package($p);DB::table('subjects')->where('id',$this->subjectId)->update(['is_active'=>false]);
        $this->actingAs($this->admin)->postJson(route('admin.exam-packages.store'),$this->ed($p))->assertNotFound();
        $this->patchJson(route('admin.exam-packages.update',$e->id),$this->eu($e))->assertNotFound();
        $this->assertDatabaseCount('exam_packages',1);
    }
    // 20
    public function test_other_school_calendar_period_and_subject_are_rejected(): void
    {
        [$s,$a,$semester,$subject,$foreignPeriod]=$this->foreignContext();$p=$this->period();$this->actingAs($this->admin);
        $this->postJson(route('admin.exam-periods.store'),$this->pd(['semester_id'=>$semester]))->assertNotFound();
        $this->postJson(route('admin.exam-packages.store'),$this->ed($foreignPeriod))->assertNotFound();
        $this->postJson(route('admin.exam-packages.store'),$this->ed($p,['subject_id'=>$subject]))->assertNotFound();
        $this->assertDatabaseCount('exam_packages',1);
    }
    // 21
    public function test_other_school_records_are_hidden_on_read_and_write(): void
    {
        [$s,$a,$sem,$sub,$p,$e]=$this->foreignContext();$this->actingAs($this->admin);
        $this->get(route('admin.exam-periods.index'))->assertOk()->assertDontSee('PAS-01');
        $this->get(route('admin.exam-packages.index'))->assertOk()->assertDontSee('PAS Matematika');
        $this->get(route('admin.exam-periods.edit',$p->id))->assertNotFound();$this->patchJson(route('admin.exam-periods.update',$p->id),$this->pu($p))->assertNotFound();
        $this->get(route('admin.exam-packages.edit',$e->id))->assertNotFound();$this->patchJson(route('admin.exam-packages.update',$e->id),$this->eu($e))->assertNotFound();
    }
    // 22
    public function test_teacher_and_student_cannot_manage_exam_foundation(): void
    {
        $p=$this->period();$e=$this->package($p);
        foreach ([User::factory()->for($this->school)->teacher()->create(),User::factory()->for($this->school)->student()->create()] as $actor) {
            $this->actingAs($actor)->get(route('admin.exam-periods.index'))->assertForbidden();
            $this->postJson(route('admin.exam-periods.store'),$this->pd())->assertForbidden();
            $this->get(route('admin.exam-packages.edit',$e->id))->assertForbidden();
            $this->patchJson(route('admin.exam-packages.update',$e->id),$this->eu($e))->assertForbidden();
        }
    }
    // 23
    public function test_fresh_admin_authorization_is_checked_inside_transaction(): void
    {
        $p=$this->period();DB::table('users')->where('id',$this->admin->id)->update(['is_active'=>false]);
        try { $this->exams->updatePeriod($this->admin,$p->id,$this->pu($p,['name'=>'Tidak boleh'])); $this->fail('Inactive admin accepted.'); }
        catch (HttpExceptionInterface $e) { $this->assertSame(403,$e->getStatusCode()); }
        $this->assertSame($p->name,$p->fresh()->name);
    }
    // 24
    public function test_cross_school_package_foreign_key_is_enforced(): void
    {
        [$s,$a,$sem,$sub,$foreignPeriod]=$this->foreignContext();
        $this->expectException(QueryException::class);
        DB::table('exam_packages')->insert(['school_id'=>$this->school->id,'exam_period_id'=>$foreignPeriod->id,'subject_id'=>$this->subjectId,'created_by'=>$this->admin->id,'created_at'=>now(),'updated_at'=>now()]);
    }
    // 25
    public function test_failed_version_creation_rolls_back_package_and_period_revision(): void
    {
        $p=$this->period();
        // Fail after package insertion but before version insertion; event belongs only to this test's app instance.
        ExamVersion::creating(fn () => throw new \RuntimeException('Injected failure'));
        try { $this->package($p); $this->fail('Injected failure ignored.'); }
        catch (\RuntimeException $e) { $this->assertSame('Injected failure',$e->getMessage()); }
        $this->assertDatabaseCount('exam_packages',0);$this->assertDatabaseCount('exam_versions',0);$this->assertSame(0,$p->fresh()->revision);
    }
}
