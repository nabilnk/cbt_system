<?php
namespace Tests\Feature;

use App\Models\{ExamPackage, ExamPeriod, ExamSession, ExamSessionAdmission, ExamAttempt, ExamAdmissionRecovery, ExamPracticeAnswer, ExamAttemptQuestion, ExamMainSyncReceipt, ExamSecurityEvent, QuestionMedia, ExamVersion, Question, QuestionVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService, ExamQuestionService, ExamPracticeService, ExamSessionService, ExamLifecycleService, ExamAdmissionService, ExamAttemptService, ExamRecoveryService, PracticeEngineService, MainExamEngineService, ExamSecurityService, ExamSubmissionService, ExamEngineAuditService};
use App\Services\Questions\{QuestionBankService, ObjectiveQuestionService, WrittenQuestionService, QuestionPublicationService, DraftRevision, RichDocumentService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ExamEngineIntegrationTest extends TestCase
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

    private function runPractice(bool $start=true): array
    {
        [$s,$g]=$this->granted(); $this->prepared($s);
        $a=ExamAttempt::query()->sole();
        if ($start) $this->postJson($this->url('practice.start',$s),['attempt_id'=>$a->id,'confirm'=>1])->assertRedirect($this->url('practice',$s));
        return [$s,$a->fresh(),$g];
    }

    private function configure(bool $shuffleQ=false,bool $shuffleA=false,string $mode='free'): void
    {
        $this->package=$this->config->save($this->admin,$this->package->id,$this->ref($this->package)+[
            'class_ids'=>[$this->classId],'duration_minutes'=>90,'submit_mode'=>'flexible','navigation_mode'=>$mode,
            'scoring_mode'=>'regular','weight_mode'=>'equal','shuffle_questions'=>$shuffleQ?'1':'0',
            'shuffle_answers'=>$shuffleA?'1':'0','show_result'=>'0','violation_tolerance'=>2]);
    }
    private function mainTypes(array $types): array
    {
        $ids=[];
        foreach ($types as $i=>$type) $ids[]=$this->version($this->question($type,'Utama '.($i+1)))->id;
        $this->package=app(ExamQuestionService::class)->save($this->admin,$this->package->id,$this->ref($this->package)+[
            'selection'=>json_encode(array_map(fn($id)=>['version_id'=>(string)$id,'weight_points'=>1],$ids),JSON_THROW_ON_ERROR)]);
        return $ids;
    }
    private function completePractice(): array
    {
        [$s,$a,$g]=$this->runPractice();
        $this->postJson($this->url('practice.finish',$s),['attempt_id'=>$a->id,'revision'=>$a->practice_revision,'confirm'=>1])->assertRedirect();
        return [$s,$a->fresh(),$g];
    }
    private function startData(ExamAttempt $a): array { return ['attempt_id'=>$a->id,'confirm'=>1]; }
    private function main(bool $start=true): array
    {
        [$s,$a,$g]=$this->completePractice();
        if ($start) $this->postJson($this->url('main.start',$s),$this->startData($a))->assertRedirect($this->url('main',$s));
        return [$s,$a->fresh(),$g];
    }
    private function mainEngine(): MainExamEngineService { return app(MainExamEngineService::class); }
    private function viewMain(ExamSession $s,?int $pos=null): array
    { return $this->mainEngine()->show($this->student,$s->id,$this->browser,self::DESKTOP,$pos); }
    private function mainUrl(ExamSession $s,int $pos): string { return route('student.exam-sessions.main',[$s->id,$pos]); }
    private function answerUrl(ExamSession $s,int $pos): string { return route('student.exam-sessions.main.answer',[$s->id,$pos]); }
    private function answerData(ExamAttempt $a,mixed $value,string $action='save'): array
    { return ['attempt_id'=>$a->id,'revision'=>$a->main_revision,'answer'=>$value,'action'=>$action]; }
    private function snapshot(ExamAttempt $a): \Illuminate\Support\Collection
    { return ExamAttemptQuestion::query()->where('exam_attempt_id',$a->id)->orderBy('position')->get(); }
    private function saveMain(ExamSession $s,ExamAttempt $a,int $pos,mixed $value,string $action='save'): void
    {
        $this->postJson($this->answerUrl($s,$pos),$this->answerData($a,$value,$action))
            ->assertRedirect($this->mainUrl($s,$action==='next'?$pos+1:$pos));
    }
    private function syncUrl(ExamSession $s,int $pos=1): string
    { return route('student.exam-sessions.main.sync',[$s->id,$pos]); }
    private function payload(ExamAttempt $a,mixed $answer='item_01',bool $flagged=false,string $action='save',?int $target=null): array
    {
        return ['attempt_id'=>$a->id,'revision'=>$a->main_revision,'request_id'=>(string)Str::uuid(),
            'answer'=>$answer,'flagged'=>$flagged,'action'=>$action,'target'=>$target];
    }
    private function sendSync(ExamSession $s,array $data,int $pos=1): \Illuminate\Testing\TestResponse
    { return $this->postJson($this->syncUrl($s,$pos),$data); }
    private function securityUrl(ExamSession $s): string { return route('student.exam-sessions.main.security.report',$s->id); }
    private function eventData(ExamAttempt $a,string $kind='fullscreen_exit'): array
    { return ['attempt_id'=>$a->id,'epoch'=>$a->security_epoch,'event_id'=>(string)Str::uuid(),'kind'=>$kind]; }
    private function report(ExamSession $s,ExamAttempt $a,string $kind='fullscreen_exit'): \Illuminate\Testing\TestResponse
    { return $this->postJson($this->securityUrl($s),$this->eventData($a->fresh(),$kind)); }
    private function tickAfter(int $seconds): void { $this->travelTo(now('UTC')->copy()->addSeconds($seconds)); }
    private function staffSecurity(string $action,?ExamAttempt $a=null,string $prefix='admin'): string
    { return route($prefix.'.exam-security.'.$action,$a?[$a->id]:[]); }
    private function unblockData(ExamAttempt $a): array
    { return ['epoch'=>$a->security_epoch,'reason'=>'Identitas dan kondisi diperiksa','confirm'=>1]; }
    private function tolerance(int $n): void
    {
        $this->package=$this->config->save($this->admin,$this->package->id,$this->ref($this->package)+[
            'class_ids'=>[$this->classId],'duration_minutes'=>90,'submit_mode'=>'flexible','navigation_mode'=>'free',
            'scoring_mode'=>'regular','weight_mode'=>'equal','shuffle_questions'=>'0','shuffle_answers'=>'0',
            'show_result'=>'0','violation_tolerance'=>$n]);
    }
    private function blocked(): array
    {
        $this->tolerance(0); [$s,$a,$g]=$this->main(); $this->report($s,$a)->assertOk()->assertJsonPath('blocked',true);
        return [$s,$a->fresh(),$g];
    }
    private function submission(): ExamSubmissionService { return app(ExamSubmissionService::class); }
    private function submitData(ExamAttempt $a,string $intent='manual'): array
    { return ['attempt_id'=>$a->id,'revision'=>$a->main_revision,'intent'=>$intent,'confirm'=>1]; }
    private function sendSubmit(ExamSession $s,ExamAttempt $a,string $intent='manual'): \Illuminate\Testing\TestResponse
    { return $this->postJson($this->url('main.submit',$s),$this->submitData($a,$intent)); }
    private function rule(string $mode,?int $minimum=null): void
    {
        $data=$this->ref($this->package)+['class_ids'=>[$this->classId],'duration_minutes'=>90,'submit_mode'=>$mode,'navigation_mode'=>'free',
            'scoring_mode'=>'regular','weight_mode'=>'equal','shuffle_questions'=>'0','shuffle_answers'=>'0','show_result'=>'0','violation_tolerance'=>2];
        if($minimum!==null) $data['minimum_submit_minutes']=$minimum;
        $this->package=$this->config->save($this->admin,$this->package->id,$data);
    }
    private function twoExams(): array
    {
        $p=$this->publishPackage(); $p2=$this->publishPackage($this->package());
        $s=$this->save(['version_refs'=>[$this->versionRef($p),$this->versionRef($p2)],'ends_at'=>'2026-12-02T12:00']);
        $s=$this->sessions->schedule($this->admin,$s->id,$this->scheduleData($s)); $r=$this->issue($s);
        $this->travelTo(Carbon::parse('2026-12-02 01:00:00','UTC')); $this->admit($s,$r['token']);
        $this->prepared($s); $a=ExamAttempt::query()->sole();
        $this->postJson($this->url('practice.start',$s),$this->startData($a))->assertRedirect();
        $this->postJson($this->url('practice.finish',$s),['attempt_id'=>$a->id,'revision'=>$a->fresh()->practice_revision,'confirm'=>1])->assertRedirect();
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertRedirect();
        return [$s,$a->fresh()];
    }
    private function audit(?int $school=null): array
    { return app(ExamEngineAuditService::class)->audit($school); }
    private function practiceId(ExamAttempt $a): int
    { return (int)$a->examVersion->practiceAssignments()->firstOrFail()->question_version_id; }
    private function practiceAnswer(ExamSession $s,ExamAttempt $a,mixed $value): \Illuminate\Testing\TestResponse
    { return $this->postJson(route('student.exam-sessions.practice.answer',[$s->id,$this->practiceId($a)]),['attempt_id'=>$a->id,'revision'=>$a->practice_revision,'answer'=>$value]); }
    private function finishPractice(ExamSession $s,ExamAttempt $a): void
    { $this->postJson($this->url('practice.finish',$s),['attempt_id'=>$a->id,'revision'=>$a->fresh()->practice_revision,'confirm'=>1])->assertRedirect(); }
    private function deactivateClass(): void
    { DB::table('school_classes')->where('id',$this->classId)->update(['is_active'=>false]); }
    private function auditIssue(string $code): void
    {
        $r=$this->audit($this->school->id);
        $this->assertSame(1,$r['invalid']);
        $this->assertSame($code,$r['issues'][0]['code']);
    }

    public function test_active_main_continues_after_license_expiry(): void
    {
        [$s,$a]=$this->main(); $this->licenseUntil('2026-12-01');
        $this->get($this->url('main',$s))->assertOk()->assertSee('Pertanyaan contoh.');
        $this->sendSync($s,$this->payload($a,'item_01',true))->assertOk();
        $this->sendSubmit($s,$a->fresh())->assertOk()->assertJsonPath('status','submitted');
        $this->assertSame(['item_01'],$this->snapshot($a)->sole()->answer);
        $this->assertTrue($a->main_deadline_at->equalTo($a->fresh()->main_deadline_at));
    }
    public function test_started_practice_and_same_attempt_main_survive_license_expiry(): void
    {
        [$s,$a]=$this->runPractice(); $this->licenseUntil('2026-12-01');
        $this->practiceAnswer($s,$a,'item_01')->assertRedirect();
        $this->finishPractice($s,$a);
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertRedirect();
        $this->sendSubmit($s,$a->fresh())->assertOk();
        $this->assertDatabaseCount('exam_attempts',1); $this->assertDatabaseCount('exam_practice_answers',1);
        $this->assertNull($this->snapshot($a)->sole()->answer);
    }
    public function test_master_data_drift_does_not_stop_started_attempt(): void
    {
        [$s,$a]=$this->runPractice();
        $this->deactivateClass();
        DB::table('subjects')->where('id',$this->subjectId)->update(['is_active'=>false]);
        DB::table('users')->where('id',$this->teacher->id)->update(['is_active'=>false]);
        $this->get($this->url('preparation',$s))->assertOk();
        $this->practiceAnswer($s,$a,'item_02')->assertRedirect(); $this->finishPractice($s,$a);
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertRedirect();
        $this->sendSync($s,$this->payload($a->fresh()))->assertOk();
        $this->sendSubmit($s,$a->fresh())->assertOk();
        $this->assertSame(0,$this->audit()['invalid']);
    }
    public function test_prepared_attempt_does_not_bypass_expired_license(): void
    {
        [$s,$a]=$this->runPractice(false); $this->licenseUntil('2026-12-01');
        $this->postJson($this->url('practice.start',$s),$this->startData($a))->assertUnprocessable()->assertJsonValidationErrors('license');
        $this->assertSame('prepared',$a->fresh()->status); $this->assertNull($a->fresh()->practice_started_at);
    }
    public function test_next_exam_requires_fresh_eligibility_after_first_submission(): void
    {
        [$s,$a]=$this->twoExams(); $this->licenseUntil('2026-12-01');
        $this->sendSubmit($s,$a)->assertOk();
        $this->get($this->url('completion',$s))->assertOk()->assertSee('Persiapan Belum Tersedia')->assertDontSee('Persiapan Ujian Berikutnya');
        $this->postJson($this->url('attempt.prepare',$s),['confirm'=>1])->assertUnprocessable()->assertJsonValidationErrors('license');
        $this->assertDatabaseCount('exam_attempts',1); $this->assertSame('submitted',$a->fresh()->status);
    }
    public function test_active_recovery_after_license_expiry_preserves_snapshot_and_revokes_old_browser(): void
    {
        [$s,$a,$g]=$this->main(); $this->sendSync($s,$this->payload($a,'item_01',true))->assertOk();
        $before=$this->snapshot($a)->sole()->getRawOriginal(); $this->licenseUntil('2026-12-01');
        $new=Str::random(40); $ticket=$this->ticket($s,$new);
        $this->recovery()->decide($this->teacher,$ticket->id,$this->decision(),true);
        $this->getJson($this->url('main',$s))->assertForbidden();
        $this->switchBrowser($new); $this->get($this->url('main',$s))->assertOk();
        $this->assertSame($before,$this->snapshot($a)->sole()->getRawOriginal());
        $this->assertTrue($a->main_deadline_at->equalTo($a->fresh()->main_deadline_at));
        $this->assertNotSame($g->browser_hash,$g->fresh()->browser_hash);
    }
    public function test_recovery_of_completed_practice_is_continuation_not_new_admission(): void
    {
        [$s,$a]=$this->completePractice(); $this->deactivateClass();
        $new=Str::random(40); $ticket=$this->ticket($s,$new);
        $this->recovery()->decide($this->admin,$ticket->id,$this->decision(),true);
        $this->switchBrowser($new); $this->postJson($this->url('main.start',$s),$this->startData($a))->assertRedirect();
        $this->assertSame('in_progress',$a->fresh()->status);
    }
    public function test_pre_start_recovery_remains_strict(): void
    {
        [$s,$a]=$this->runPractice(false); $ticket=$this->ticket($s,Str::random(40)); $this->deactivateClass();
        $this->actingAs($this->admin)->postJson($this->staffUrl('approve',$ticket),$this->decision())
            ->assertUnprocessable()->assertJsonValidationErrors('enrollment');
        $this->assertSame('pending',$ticket->fresh()->status); $this->assertSame('prepared',$a->fresh()->status);
    }
    public function test_account_revocation_still_stops_active_access_but_not_worker(): void
    {
        [$s,$a]=$this->main(); DB::table('users')->where('id',$this->student->id)->update(['is_active'=>false]);
        try { $this->viewMain($s); $this->fail('Inactive account read exam'); }
        catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){ $this->assertSame(403,$e->getStatusCode()); }
        $this->travelTo($a->main_deadline_at); $this->artisan('cbt:finalize-exams')->assertExitCode(0);
        $this->assertSame('auto_submitted',$a->fresh()->status);
    }
    public function test_active_continuation_still_rejects_corrupt_pinned_revision(): void
    {
        [$s,$a]=$this->main(); $this->licenseUntil('2026-12-01');
        DB::table('exam_session_exams')->where('exam_session_id',$s->id)->increment('planned_revision');
        $this->sendSync($s,$this->payload($a))->assertStatus(409); $this->assertNull($this->snapshot($a)->sole()->answer);
    }
    public function test_fabricated_active_status_cannot_bypass_eligibility(): void
    {
        [$s,$a]=$this->runPractice(false); $this->licenseUntil('2026-12-01');
        DB::table('exam_attempts')->where('id',$a->id)->update(['status'=>'practice']);
        $this->postJson($this->url('practice.start',$s),$this->startData($a))->assertStatus(409);
        $this->assertNull($a->fresh()->practice_started_at);
    }
    public function test_security_block_remains_enforced_after_eligibility_drift(): void
    {
        [$s,$a]=$this->blocked(); $this->licenseUntil('2026-12-01');
        $this->sendSync($s,$this->payload($a))->assertStatus(423);
        $this->get($this->url('main',$s))->assertOk()->assertDontSee('Pertanyaan contoh.');
        $this->actingAs($this->teacher)->postJson($this->staffSecurity('unblock',$a,'teacher'),$this->unblockData($a))->assertRedirect();
        $this->actingAs($this->student); $this->sendSync($s,$this->payload($a->fresh()))->assertOk();
        $this->assertSame(1,$a->fresh()->violation_total);
    }
    public function test_historical_validation_does_not_relax_default_publication_validation(): void
    {
        [$s,$a]=$this->runPractice(); $q=$a->examVersion->questionAssignments()->firstOrFail()->questionVersion;
        DB::table('subjects')->where('id',$this->subjectId)->update(['is_active'=>false]);
        $q=$q->fresh();
        try { app(QuestionPublicationService::class)->validate($q->question,$q); $this->fail('Default validation accepted inactive subject'); }
        catch(ValidationException $e){ $this->assertArrayHasKey('question',$e->errors()); }
        app(QuestionPublicationService::class)->validate($q->question,$q,true);
        $this->assertSame('practice',$a->fresh()->status);
    }
    public function test_audit_accepts_prepared_practice_and_completed_practice(): void
    {
        [$s,$a]=$this->runPractice(false); $this->assertSame(0,$this->audit()['invalid']);
        $this->postJson($this->url('practice.start',$s),$this->startData($a))->assertRedirect();
        $this->practiceAnswer($s,$a->fresh(),'item_01')->assertRedirect();
        $this->assertSame(0,$this->audit()['invalid']); $this->finishPractice($s,$a);
        $this->assertSame(0,$this->audit()['invalid']);
    }
    public function test_audit_accepts_manual_submission_and_never_writes(): void
    {
        [$s,$a]=$this->main(); $this->sendSync($s,$this->payload($a,'item_02',true))->assertOk();
        $this->sendSubmit($s,$a->fresh())->assertOk();
        $before=$a->fresh()->getRawOriginal(); $q=$this->snapshot($a)->sole()->getRawOriginal();
        $this->artisan('cbt:audit-exam-engine')->expectsOutput('Checked: 1 | Invalid: 0 | Due: 0')->assertExitCode(0);
        $this->assertSame($before,$a->fresh()->getRawOriginal()); $this->assertSame($q,$this->snapshot($a)->sole()->getRawOriginal());
    }
    public function test_audit_detects_due_then_passes_after_worker(): void
    {
        [$s,$a]=$this->main(); $this->travelTo($a->main_deadline_at);
        $this->artisan('cbt:audit-exam-engine')->expectsOutput('Checked: 1 | Invalid: 0 | Due: 1')->assertExitCode(1);
        $this->assertSame('in_progress',$a->fresh()->status);
        $this->artisan('cbt:finalize-exams')->assertExitCode(0);
        $this->artisan('cbt:audit-exam-engine')->expectsOutput('Checked: 1 | Invalid: 0 | Due: 0')->assertExitCode(0);
        $this->assertSame('auto_submitted',$a->fresh()->status);
    }
    public function test_audit_scope_and_invalid_school_option(): void
    {
        [$s,$a]=$this->main(); $foreign=School::factory()->create();
        $this->artisan('cbt:audit-exam-engine',['--school'=>(string)$foreign->id])->expectsOutput('Checked: 0 | Invalid: 0 | Due: 0')->assertExitCode(0);
        $this->artisan('cbt:audit-exam-engine',['--school'=>'bad'])->expectsOutput('School ID tidak valid.')->assertExitCode(1);
        $this->assertSame(1,$this->audit($this->school->id)['checked']);
    }
    public function test_audit_reports_invalid_clock_and_worker_does_not_ignore_missing_deadline(): void
    {
        [$s,$a]=$this->main(); DB::table('exam_attempts')->where('id',$a->id)->update(['main_deadline_at'=>null]);
        $this->auditIssue('clock');
        $this->artisan('cbt:finalize-exams')->expectsOutput('Main: 0 | Practice: 0 | Failed: 1')->assertExitCode(1);
        $this->assertSame('in_progress',$a->fresh()->status); $this->assertNull($a->fresh()->submitted_at);
    }
    public function test_audit_and_worker_reject_corrupt_snapshot(): void
    {
        [$s,$a]=$this->main(); $q=$this->snapshot($a)->sole();
        $q->option_order=['items'=>['fake'],'targets'=>[]]; $q->save();
        $this->auditIssue('main_snapshot'); $this->travelTo($a->main_deadline_at);
        $this->artisan('cbt:finalize-exams')->expectsOutput('Main: 0 | Practice: 0 | Failed: 1')->assertExitCode(1);
        $this->assertNull($a->fresh()->submitted_at);
    }
    public function test_audit_rejects_corrupt_stored_response_without_exposing_it(): void
    {
        [$s,$a]=$this->main(); $q=$this->snapshot($a)->sole();
        $q->answer=['PRIVATE_INVALID_RESPONSE']; $q->saved_at=now('UTC'); $q->save();
        $this->auditIssue('main_snapshot');
        $this->assertSame(1,\Illuminate\Support\Facades\Artisan::call('cbt:audit-exam-engine'));
        $output=\Illuminate\Support\Facades\Artisan::output();
        $this->assertStringContainsString('School #'.$this->school->id.' | Attempt #'.$a->id.' | main_snapshot',$output);
        $this->assertStringNotContainsString('PRIVATE_INVALID_RESPONSE',$output);
        $this->assertSame(['PRIVATE_INVALID_RESPONSE'],$q->fresh()->answer);
    }
    public function test_audit_rejects_corrupt_practice_response(): void
    {
        [$s,$a]=$this->runPractice(); $this->practiceAnswer($s,$a,'item_01')->assertRedirect();
        $r=ExamPracticeAnswer::query()->sole(); $r->answer=['fake']; $r->save();
        $this->auditIssue('practice_answer');
    }
    public function test_audit_rejects_inconsistent_receipt(): void
    {
        [$s,$a]=$this->main(); $this->sendSync($s,$this->payload($a))->assertOk();
        $r=ExamMainSyncReceipt::query()->sole(); $ack=$r->ack; $ack['revision']=999; $r->ack=$ack; $r->save();
        $this->auditIssue('receipt');
    }
    public function test_audit_accepts_security_history_and_detects_counter_drift(): void
    {
        [$s,$a]=$this->blocked(); $this->assertSame(0,$this->audit()['invalid']);
        $this->actingAs($this->teacher)->postJson($this->staffSecurity('unblock',$a,'teacher'),$this->unblockData($a))->assertRedirect();
        $this->assertSame(0,$this->audit()['invalid']);
        DB::table('exam_attempts')->where('id',$a->id)->increment('violation_total'); $this->auditIssue('security');
    }
    public function test_audit_rejects_nonterminal_gap_in_multi_exam_sequence(): void
    {
        [$s,$a]=$this->twoExams(); $this->sendSubmit($s,$a)->assertOk(); $this->prepared($s);
        // Simulate corrupt historical sequence, never a production operation.
        DB::table('exam_attempts')->where('id',$a->id)->update(['status'=>'in_progress','submitted_at'=>null]);
        $r=$this->audit(); $this->assertSame(2,$r['invalid']);
        $this->assertSame(['sequence','sequence'],array_column($r['issues'],'code'));
    }
    public function test_full_lifecycle_two_exams_with_audit_and_terminal_retry(): void
    {
        [$s,$a]=$this->twoExams(); $this->sendSync($s,$this->payload($a,'item_01',true))->assertOk();
        $this->sendSubmit($s,$a->fresh())->assertOk(); $this->prepared($s);
        $b=ExamAttempt::query()->where('id','!=',$a->id)->sole();
        $this->postJson($this->url('practice.start',$s),$this->startData($b))->assertRedirect();
        $this->finishPractice($s,$b); $this->postJson($this->url('main.start',$s),$this->startData($b))->assertRedirect();
        $this->sendSubmit($s,$a)->assertOk()->assertJsonPath('attempt_id',$a->id);
        $this->sendSync($s,$this->payload($b->fresh(),'item_02'))->assertOk();
        $this->travelTo($b->fresh()->main_deadline_at); $this->artisan('cbt:finalize-exams')->assertExitCode(0);
        $this->get($this->url('completion',$s))->assertOk()->assertSee('Seluruh Ujian Selesai');
        $this->artisan('cbt:audit-exam-engine')->expectsOutput('Checked: 2 | Invalid: 0 | Due: 0')->assertExitCode(0);
        $this->assertSame(['item_01'],$this->snapshot($a)->sole()->answer); $this->assertSame(['item_02'],$this->snapshot($b)->sole()->answer);
    }
}