<?php
namespace Tests\Feature;

use App\Models\{ExamPackage, ExamPeriod, ExamSession, ExamSessionAdmission, ExamAttempt, ExamAdmissionRecovery, ExamVersion, Question, QuestionVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService, ExamQuestionService, ExamPracticeService, ExamSessionService, ExamLifecycleService, ExamAdmissionService, ExamAttemptService, ExamRecoveryService};
use App\Services\Questions\{QuestionBankService, ObjectiveQuestionService, WrittenQuestionService, QuestionPublicationService, DraftRevision};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ExamAttemptRecoveryTest extends TestCase
{
    use RefreshDatabase;
    private School $school;
    private User $admin;
    private User $teacher;
    private User $student;
    private ExamPeriod $period;
    private int $subjectId;
    private int $semesterId;
    private int $classId;
    private ExamFoundationService $exams;
    private ExamConfigurationService $config;
    private QuestionBankService $bank;
    private ExamSessionService $sessions;
    private ExamPackage $package;
    private string $browser;
    private const DESKTOP = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130.0.0.0";

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-12-01 00:00:00','UTC'));
        Storage::fake('question_media');
        $this->school=School::factory()->create(['timezone'=>'Asia/Jakarta']);
        $this->admin=User::factory()->for($this->school)->admin()->create();
        $this->teacher=User::factory()->for($this->school)->teacher()->create();
        config(['cbt.school_code'=>$this->school->code]);
        $this->exams=app(ExamFoundationService::class);
        $this->config=app(ExamConfigurationService::class);
        $this->bank=app(QuestionBankService::class);
        $this->sessions=app(ExamSessionService::class);
        [$this->subjectId,$this->semesterId,$this->classId]=$this->academic($this->school);
        $this->period=$this->exams->createPeriod($this->admin,['semester_id'=>$this->semesterId,'code'=>'PAS-01','name'=>'PAS','starts_on'=>'2026-12-01','ends_on'=>'2026-12-15']);
        $this->student=$this->studentIn($this->classId);
        $this->package=$this->package();
        $this->licenseUntil('2027-06-30');
        $this->browser=Str::random(40);
        $this->withCookie(config("session.cookie"),$this->browser);
        $this->withCredentials();
        $this->withHeader("User-Agent", self::DESKTOP);
        $this->actingAs($this->student);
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

    private function studentIn(int $classId,bool $active=true): User
    {
        // Fixture enrollment only: bypass license creation, not session validation.
        $student=User::factory()->for($this->school)->student()->create(['is_active'=>$active]);
        DB::table('student_enrollments')->insert(['school_id'=>$this->school->id,'student_id'=>$student->id,
            'academic_year_id'=>$this->period->academic_year_id,'school_class_id'=>$classId,'current_slot'=>1,
            'started_at'=>now(),'ended_at'=>null,'created_at'=>now(),'updated_at'=>now()]);
        return $student;
    }
    private function classB(): int
    { return app(MasterCatalogService::class)->saveSchoolClass($this->school,['academic_year_id'=>$this->period->academic_year_id,'grade'=>10,'name'=>'B','is_active'=>true])->id; }
    private function package(?int $class=null,?ExamPeriod $period=null,bool $ready=true): ExamPackage
    {
        $p=$this->exams->createPackage($this->admin,['exam_period_id'=>($period??$this->period)->id,'subject_id'=>$this->subjectId,'title'=>'Paket contoh']);
        if (!$ready) return $p;
        $p=$this->config->save($this->admin,$p->id,$this->ref($p)+[
            'class_ids'=>[$class??$this->classId],'duration_minutes'=>90,'submit_mode'=>'flexible','navigation_mode'=>'free',
            'scoring_mode'=>'regular','weight_mode'=>'equal','shuffle_questions'=>'0','shuffle_answers'=>'1','show_result'=>'0','violation_tolerance'=>2]);
        $main=$this->version($this->question());
        $practice=$this->version($this->question('single_choice','Latihan'));
        $p=app(ExamQuestionService::class)->save($this->admin,$p->id,$this->ref($p)+['selection'=>json_encode([['version_id'=>(string)$main->id,'weight_points'=>1]],JSON_THROW_ON_ERROR)]);
        return app(ExamPracticeService::class)->save($this->admin,$p->id,$this->ref($p)+['duration_minutes'=>5,'instructions'=>'Baca petunjuk.',
            'selection'=>json_encode([['version_id'=>(string)$practice->id,'weight_points'=>1]],JSON_THROW_ON_ERROR)]);
    }
    private function ref(ExamPackage $p): array
    { $v=$p->latestVersion()->firstOrFail(); return ['version_id'=>$v->id,'draft_revision'=>$v->draft_revision]; }
    private function versionRef(ExamPackage $p): string
    { $v=$this->ref($p); return $v['version_id'].':'.$v['draft_revision']; }
    private function data(array $extra=[]): array
    { return array_replace(['exam_period_id'=>$this->period->id,'code'=>'S1','name'=>'Sesi 1','starts_at'=>'2026-12-02T08:00','ends_at'=>'2026-12-02T10:00',
        'version_refs'=>[$this->versionRef($this->package)],'class_ids'=>[$this->classId],'supervisor_ids'=>[$this->teacher->id],'token_ttl_minutes'=>15,'enrollment_mode'=>'all'],$extra); }
    private function save(array $extra=[]): ExamSession
    { return $this->sessions->save($this->admin,null,$this->data($extra)); }
    private function licenseUntil(string $date): void
    {
        $relation=$this->school->license();
        $license=$relation->first()??$relation->getRelated()->newInstance();
        $license->forceFill(['expires_on'=>$date,'student_limit'=>500]);
        $relation->save($license);
    }
    private function lifecycle(): ExamLifecycleService { return app(ExamLifecycleService::class); }
    private function publishPackage(?ExamPackage $p=null): ExamPackage
    { $p??=$this->package; return $this->lifecycle()->publish($this->admin,$p->id,$this->ref($p)+['confirm'=>1]); }
    private function scheduleData(ExamSession $s): array { return ['revision'=>$s->revision,'confirm'=>1]; }
    private function publishedPlan(array $extra=[]): ExamSession
    { $this->publishPackage(); return $this->save($extra); }
    private function scheduled(): ExamSession
    { $s=$this->publishedPlan(); return $this->sessions->schedule($this->admin,$s->id,$this->scheduleData($s)); }
    private function exam(ExamPackage $p): ExamVersion { return $p->latestVersion()->firstOrFail(); }

    private function issue(ExamSession $s): array
    {
        return $this->sessions->issueToken($this->admin, $s->id, ['revision'=>$s->fresh()->revision]);
    }
    private function ready(bool $open = true): array
    {
        $result=$this->issue($this->scheduled());
        if ($open) $this->travelTo(Carbon::parse('2026-12-02 01:00:00','UTC'));
        return [$result['session'],$result['token']];
    }
    private function admission(): ExamAdmissionService { return app(ExamAdmissionService::class); }
    private function url(string $name, ?ExamSession $s = null): string
    { return route('student.exam-sessions.'.$name, $s ? [$s->id] : []); }
    private function admit(ExamSession $s, mixed $token, ?string $browser = null): ExamSessionAdmission
    { return $this->admission()->admit($this->student,$s->id,$browser??$this->browser,$token,self::DESKTOP); }
    private function assertNoGrant(): void { $this->assertDatabaseCount('exam_session_admissions',0); }

    private function granted(): array
    {
        [$s,$token]=$this->ready();
        return [$s,$this->admit($s,$token)];
    }
    private function attempts(): ExamAttemptService { return app(ExamAttemptService::class); }
    private function recovery(): ExamRecoveryService { return app(ExamRecoveryService::class); }
    private function prepared(ExamSession $s): array
    { return $this->attempts()->prepare($this->student,$s->id,$this->browser,self::DESKTOP); }
    private function ticket(ExamSession $s,string $browser): ExamAdmissionRecovery
    { return $this->recovery()->request($this->student,$s->id,$browser,self::DESKTOP,['reason'=>'Komputer bermasalah']); }
    private function decision(): array { return ['reason'=>'Identitas dan referensi diperiksa','confirm'=>1]; }
    private function staffUrl(string $action,?ExamAdmissionRecovery $r=null,string $prefix='admin'): string
    { return route($prefix.'.exam-recoveries.'.$action,$r?[$r->id]:[]); }
    private function switchBrowser(string $browser): void
    { $this->withCookie(config('session.cookie'),$browser); }

    public function test_preparation_link_and_attempt_page_require_grant(): void
    {
        [$s,$token]=$this->ready();
        $this->getJson($this->url('attempt',$s))->assertForbidden();
        $this->postJson($this->url('attempt.prepare',$s),['confirm'=>1])->assertForbidden();
        $this->admit($s,$token);
        $this->get($this->url('preparation',$s))->assertOk()->assertSee($this->url('attempt.prepare',$s));
        $this->assertDatabaseCount('exam_attempts',0);
    }
    public function test_prepare_pins_version_and_never_starts_timer(): void
    {
        [$s,$g]=$this->granted();
        $row=$s->exams()->firstOrFail();
        $this->postJson($this->url('attempt.prepare',$s),['confirm'=>1])->assertRedirect($this->url('attempt',$s));
        $a=ExamAttempt::query()->sole();
        $this->assertSame((int)$row->exam_version_id,(int)$a->exam_version_id);
        $this->assertSame($row->planned_revision,$a->planned_revision);
        $this->assertSame($this->student->id,(int)$a->student_id);
        $this->assertSame(ExamAttempt::PREPARED,$a->status);
        $this->assertNull($a->submitted_at);
        $this->assertSame('2026-12-02 01:00:00',$a->prepared_at->format('Y-m-d H:i:s'));
    }
    public function test_get_never_creates_attempt_and_output_has_no_question_content(): void
    {
        [$s,$g]=$this->granted();
        $this->getJson($this->url('attempt',$s))->assertNotFound();
        $this->assertDatabaseCount('exam_attempts',0);
        $this->prepared($s);
        $this->get($this->url('attempt',$s))->assertOk()->assertSee('Persiapan tersimpan')
            ->assertDontSee('Pertanyaan contoh.')->assertDontSee($g->browser_hash);
    }
    public function test_repeated_prepare_and_token_rotation_keep_attempt(): void
    {
        [$s,$g]=$this->granted();
        $a=$this->prepared($s);
        $this->issue($s);
        $this->travelTo(Carbon::parse('2026-12-02 01:16:00','UTC'));
        $this->assertSame($a,$this->prepared($s));
        $this->assertDatabaseCount('exam_attempts',1);
    }
    public function test_client_cannot_choose_version_or_status_and_must_confirm(): void
    {
        [$s,$g]=$this->granted();
        $this->postJson($this->url('attempt.prepare',$s),['confirm'=>1,'exam_version_id'=>999,'status'=>'submitted'])
            ->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->postJson($this->url('attempt.prepare',$s),[])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->assertDatabaseCount('exam_attempts',0);
    }
    public function test_first_exam_selected_and_later_exam_locked(): void
    {
        $p=$this->publishPackage(); $p2=$this->publishPackage($this->package());
        $s=$this->save(['version_refs'=>[$this->versionRef($p),$this->versionRef($p2)],'ends_at'=>'2026-12-02T12:00']);
        $s=$this->sessions->schedule($this->admin,$s->id,$this->scheduleData($s));
        $r=$this->issue($s); $this->travelTo(Carbon::parse('2026-12-02 01:00:00','UTC'));
        $this->admit($s,$r['token']);
        $a=$this->prepared($s);
        $this->assertSame(1,$a['position']); $this->assertSame(2,$a['total_exams']);
        $this->assertSame((int)$this->exam($p)->id,(int)ExamAttempt::query()->sole()->exam_version_id);
        $this->assertSame($a,$this->prepared($s));
        $this->assertDatabaseCount('exam_attempts',1);
        // Simulate an invalid future row: the resolver must not skip or silently accept it.
        $second=$s->exams()->where('position',2)->firstOrFail();
        $bad=ExamAttempt::query()->sole()->getRawOriginal();
        unset($bad['id']);
        $bad['exam_version_id']=$second->exam_version_id;
        $bad['planned_revision']=$second->planned_revision;
        $badId=DB::table('exam_attempts')->insertGetId($bad);
        $this->postJson($this->url('attempt.prepare',$s),['confirm'=>1])->assertStatus(409);
        DB::table('exam_attempts')->where('id',$badId)->delete();
        // Synthetic terminal state only in testing: progression is not exposed by a submit route yet.
        DB::table('exam_attempts')->where('id',$a['id'])->update(['status'=>'submitted','submitted_at'=>now('UTC')]);
        $next=$this->prepared($s);
        $this->assertSame(2,$next['position']);
        $this->assertNotSame($a['id'],$next['id']);
        $this->assertDatabaseCount('exam_attempts',2);
    }
    public function test_new_version_of_package_does_not_replace_pinned_attempt(): void
    {
        [$s,$g]=$this->granted();
        $old=$s->exams()->firstOrFail()->exam_version_id;
        $p=$this->package->fresh();
        $new=$this->lifecycle()->revise($this->admin,$p->id,$this->ref($p)+['confirm'=>1]);
        $this->publishPackage($new);
        $this->prepared($s);
        $this->assertSame((int)$old,(int)ExamAttempt::query()->sole()->exam_version_id);
        // Even a valid published version cannot be inserted if it is not scheduled in this session.
        $bad=ExamAttempt::query()->sole()->getRawOriginal(); unset($bad['id']);
        $bad['exam_version_id']=$this->exam($new)->id;
        $bad['planned_revision']=$this->exam($new)->draft_revision;
        try { DB::table('exam_attempts')->insert($bad); $this->fail('Unscheduled version inserted'); }
        catch (QueryException $e) { $this->assertDatabaseCount('exam_attempts',1); }
    }
    public function test_attempt_rechecks_remaining_time_and_license(): void
    {
        [$s,$g]=$this->granted();
        $this->travelTo(Carbon::parse('2026-12-02 01:26:00','UTC'));
        $this->postJson($this->url('attempt.prepare',$s),['confirm'=>1])->assertUnprocessable()->assertJsonValidationErrors('session');
        $this->travelTo(Carbon::parse('2026-12-02 01:00:00','UTC'));
        $this->licenseUntil('2026-12-01');
        $this->postJson($this->url('attempt.prepare',$s),['confirm'=>1])->assertUnprocessable()->assertJsonValidationErrors('license');
        $this->assertDatabaseCount('exam_attempts',0);
    }
    public function test_other_browser_cannot_prepare_or_read_attempt(): void
    {
        [$s,$g]=$this->granted(); $this->prepared($s);
        $this->switchBrowser(Str::random(40));
        $this->getJson($this->url('attempt',$s))->assertForbidden();
        $this->postJson($this->url('attempt.prepare',$s),['confirm'=>1])->assertForbidden();
        $this->assertDatabaseCount('exam_attempts',1);
    }
    public function test_attempt_scope_other_student_and_staff(): void
    {
        [$s,$g]=$this->granted(); $this->prepared($s);
        $this->actingAs($this->studentIn($this->classId))->getJson($this->url('attempt',$s))->assertNotFound();
        $this->actingAs($this->admin)->postJson($this->url('attempt.prepare',$s),['confirm'=>1])->assertForbidden();
        $this->assertDatabaseCount('exam_attempts',1);
    }
    public function test_recovery_requires_existing_grant_and_different_browser(): void
    {
        [$s,$token]=$this->ready();
        $this->postJson($this->url('recovery.store',$s),['reason'=>'Pindah'])->assertForbidden();
        $this->admit($s,$token);
        $this->postJson($this->url('recovery.store',$s),['reason'=>'Pindah'])->assertStatus(409);
        $this->assertDatabaseCount('exam_admission_recoveries',0);
    }
    public function test_recovery_request_is_bound_and_idempotent_without_transfer(): void
    {
        [$s,$g]=$this->granted(); $browser=Str::random(40);
        $this->switchBrowser($browser);
        $this->postJson($this->url('recovery.store',$s),['reason'=>'Pindah komputer'])->assertRedirect($this->url('recovery',$s));
        $r=ExamAdmissionRecovery::query()->sole();
        $this->assertSame(hash_hmac('sha256',$browser,(string)config('app.key')),$r->to_browser_hash);
        $this->assertSame($g->browser_hash,$r->from_browser_hash);
        $this->assertSame($g->browser_hash,$g->fresh()->browser_hash);
        $this->assertSame($r->id,$this->ticket($s,$browser)->id);
        $this->assertArrayNotHasKey('to_browser_hash',$r->toArray());
        $this->assertArrayNotHasKey('from_browser_hash',$r->toArray());
        $this->assertDatabaseCount('exam_admission_recoveries',1);
    }
    public function test_recovery_status_is_visible_only_to_requesting_browser(): void
    {
        [$s,$g]=$this->granted(); $browser=Str::random(40); $r=$this->ticket($s,$browser);
        $this->switchBrowser($browser);
        $this->get($this->url('recovery',$s))->assertOk()->assertSee($r->reference)->assertDontSee($r->to_browser_hash);
        $this->switchBrowser(Str::random(40));
        $this->get($this->url('recovery',$s))->assertOk()->assertDontSee($r->reference);
    }
    public function test_admin_approval_transfers_grant_and_keeps_prepared_attempt(): void
    {
        [$s,$g]=$this->granted(); $a=$this->prepared($s); $browser=Str::random(40); $r=$this->ticket($s,$browser);
        $this->actingAs($this->admin)->postJson($this->staffUrl('approve',$r),$this->decision())->assertRedirect($this->staffUrl('index'));
        $this->assertSame('approved',$r->fresh()->status);
        $this->assertSame($this->admin->id,(int)$r->fresh()->decided_by);
        $this->assertSame($r->to_browser_hash,$g->fresh()->browser_hash);
        $this->assertSame($g->getRawOriginal('admitted_at'),$g->fresh()->getRawOriginal('admitted_at'));
        $this->actingAs($this->student);
        $this->switchBrowser($browser);
        $this->get($this->url('recovery',$s))->assertRedirect($this->url('preparation',$s));
        $this->get($this->url('attempt',$s))->assertOk();
        $this->assertSame($a['id'],(int)ExamAttempt::query()->sole()->id);
        $this->assertDatabaseCount('exam_session_admissions',1);
    }
    public function test_old_browser_loses_access_after_transfer(): void
    {
        [$s,$g]=$this->granted(); $this->prepared($s); $r=$this->ticket($s,Str::random(40));
        $this->recovery()->decide($this->admin,$r->id,$this->decision(),true);
        $this->getJson($this->url('preparation',$s))->assertForbidden();
        $this->getJson($this->url('attempt',$s))->assertForbidden();
        $this->postJson($this->url('attempt.prepare',$s),['confirm'=>1])->assertForbidden();
        $this->postJson($this->url('admit',$s),['token'=>$this->issue($s)['token']])->assertStatus(409);
    }
    public function test_assigned_teacher_can_list_and_approve(): void
    {
        [$s,$g]=$this->granted(); $r=$this->ticket($s,Str::random(40));
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))->assertOk()
            ->assertSee(route('teacher.exam-monitoring.index'))
            ->assertDontSee($this->staffUrl('index',null,'teacher'));
        $this->get($this->staffUrl('index',null,'teacher'))->assertOk()->assertSee($r->reference)->assertDontSee($r->to_browser_hash);
        $this->postJson($this->staffUrl('approve',$r,'teacher'),$this->decision())->assertRedirect($this->staffUrl('index',null,'teacher'));
        $this->assertSame($this->teacher->id,(int)$r->fresh()->decided_by);
    }
    public function test_unassigned_teacher_cannot_read_or_decide(): void
    {
        [$s,$g]=$this->granted(); $r=$this->ticket($s,Str::random(40));
        $other=User::factory()->for($this->school)->teacher()->create();
        $this->actingAs($other)->get($this->staffUrl('index',null,'teacher'))->assertOk()->assertDontSee($r->reference);
        $this->postJson($this->staffUrl('approve',$r,'teacher'),$this->decision())->assertNotFound();
        $this->assertSame('pending',$r->fresh()->status);
    }
    public function test_foreign_school_staff_and_student_cannot_decide(): void
    {
        [$s,$g]=$this->granted(); $r=$this->ticket($s,Str::random(40));
        $this->postJson($this->staffUrl('approve',$r),$this->decision())->assertForbidden();
        $school=School::factory()->create(); config(['cbt.school_code'=>$school->code]);
        $this->actingAs(User::factory()->for($school)->admin()->create())->get($this->staffUrl('index'))->assertOk()->assertDontSee($r->reference);
        $this->postJson($this->staffUrl('approve',$r),$this->decision())->assertNotFound();
        $this->assertSame('pending',$r->fresh()->status);
    }
    public function test_rejection_keeps_binding_and_records_staff_reason(): void
    {
        [$s,$g]=$this->granted(); $r=$this->ticket($s,Str::random(40));
        $this->actingAs($this->teacher)->postJson($this->staffUrl('reject',$r,'teacher'),$this->decision())->assertRedirect($this->staffUrl('index',null,'teacher'));
        $this->assertSame('rejected',$r->fresh()->status);
        $this->assertSame($this->decision()['reason'],$r->fresh()->decision_reason);
        $this->assertSame($g->browser_hash,$g->fresh()->browser_hash);
        $this->postJson($this->staffUrl('approve',$r,'teacher'),$this->decision())->assertStatus(409);
    }
    public function test_expiry_exact_boundary_blocks_approval(): void
    {
        [$s,$g]=$this->granted(); $r=$this->ticket($s,Str::random(40));
        $this->travelTo(Carbon::parse('2026-12-02 01:10:00','UTC'));
        $this->actingAs($this->admin)->postJson($this->staffUrl('approve',$r),$this->decision())->assertStatus(409);
        $this->assertSame('expired',$r->fresh()->effectiveStatus());
        $this->assertSame($g->browser_hash,$g->fresh()->browser_hash);
    }
    public function test_approval_supersedes_other_tickets_and_cannot_replay(): void
    {
        [$s,$g]=$this->granted(); $r=$this->ticket($s,Str::random(40)); $other=$this->ticket($s,Str::random(40));
        $this->actingAs($this->admin)->postJson($this->staffUrl('approve',$r),$this->decision())->assertRedirect($this->staffUrl('index'));
        $this->assertSame('superseded',$other->fresh()->status);
        $this->postJson($this->staffUrl('approve',$r),$this->decision())->assertStatus(409);
        $this->postJson($this->staffUrl('approve',$other),$this->decision())->assertStatus(409);
        $this->assertSame($r->to_browser_hash,$g->fresh()->browser_hash);
    }
    public function test_recovery_rechecks_license_and_enrollment_before_approval(): void
    {
        [$s,$g]=$this->granted(); $r=$this->ticket($s,Str::random(40));
        $this->actingAs($this->admin);
        $this->licenseUntil('2026-12-01');
        $this->postJson($this->staffUrl('approve',$r),$this->decision())->assertUnprocessable()->assertJsonValidationErrors('license');
        $this->licenseUntil('2027-06-30');
        DB::table('school_classes')->where('id',$this->classId)->update(['is_active'=>false]);
        $this->postJson($this->staffUrl('approve',$r),$this->decision())->assertUnprocessable()->assertJsonValidationErrors('enrollment');
        $this->assertSame('pending',$r->fresh()->status);
        $this->assertSame($g->browser_hash,$g->fresh()->browser_hash);
    }
    public function test_started_attempt_cannot_use_pre_attempt_recovery(): void
    {
        [$s,$g]=$this->granted(); $a=$this->prepared($s); $r=$this->ticket($s,Str::random(40));
        // Simulated future state: no production route creates this state in 5.2.
        DB::table('exam_attempts')->where('id',$a['id'])->update(['status'=>'practice']);
        $this->switchBrowser(Str::random(40));
        $this->postJson($this->url('recovery.store',$s),['reason'=>'Pindah'])->assertStatus(409);
        $this->actingAs($this->admin)->postJson($this->staffUrl('approve',$r),$this->decision())->assertStatus(409);
        $this->assertSame($g->browser_hash,$g->fresh()->browser_hash);
    }
    public function test_staff_decision_is_atomic_on_audit_failure(): void
    {
        [$s,$g]=$this->granted(); $r=$this->ticket($s,Str::random(40)); $other=$this->ticket($s,Str::random(40));
        ExamAdmissionRecovery::updating(fn()=>throw new \RuntimeException('Injected audit failure'));
        try { $this->recovery()->decide($this->admin,$r->id,$this->decision(),true); $this->fail('Expected rollback'); }
        catch (\RuntimeException $e) { $this->assertSame('Injected audit failure',$e->getMessage()); }
        $this->assertSame('pending',$r->fresh()->status);
        $this->assertSame('pending',$other->fresh()->status);
        $this->assertSame($g->browser_hash,$g->fresh()->browser_hash);
    }
    public function test_recovery_rejects_protected_fields_and_requires_confirmation(): void
    {
        [$s,$g]=$this->granted(); $browser=Str::random(40); $this->switchBrowser($browser);
        $this->postJson($this->url('recovery.store',$s),['reason'=>'Pindah','to_browser_hash'=>'forged'])->assertUnprocessable()->assertJsonValidationErrors('request');
        $r=$this->ticket($s,$browser);
        $this->actingAs($this->admin)->postJson($this->staffUrl('approve',$r),['reason'=>'Tes'])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->postJson($this->staffUrl('approve',$r),$this->decision()+['student_id'=>999])->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->assertSame('pending',$r->fresh()->status);
    }
}
