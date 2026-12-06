<?php
namespace Tests\Feature;

use App\Models\{ExamPackage, ExamPeriod, ExamSession, ExamSessionAdmission, ExamAttempt, ExamAdmissionRecovery, ExamPracticeAnswer, ExamAttemptQuestion, ExamMainSyncReceipt, ExamSecurityEvent, QuestionMedia, ExamVersion, Question, QuestionVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService, ExamQuestionService, ExamPracticeService, ExamSessionService, ExamLifecycleService, ExamAdmissionService, ExamAttemptService, ExamRecoveryService, PracticeEngineService, MainExamEngineService, ExamSecurityService, ExamSubmissionService, ExamEngineAuditService, ExamMonitoringService};
use App\Services\Questions\{QuestionBankService, ObjectiveQuestionService, WrittenQuestionService, QuestionPublicationService, DraftRevision, RichDocumentService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ExamSupervisorActionsTest extends TestCase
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
    private function twoExams(bool $tight=false): array
    {
        $p=$this->publishPackage(); $p2=$this->publishPackage($this->package());
        $s=$this->save(['version_refs'=>[$this->versionRef($p),$this->versionRef($p2)],'ends_at'=>$tight?'2026-12-02T11:10':'2026-12-02T12:00']);
        $s=$this->sessions->schedule($this->admin,$s->id,$this->scheduleData($s)); $r=$this->issue($s);
        $this->travelTo(Carbon::parse('2026-12-02 01:00:00','UTC')); $this->admit($s,$r['token']);
        $this->prepared($s); $a=ExamAttempt::query()->sole();
        $this->postJson($this->url('practice.start',$s),$this->startData($a))->assertRedirect();
        if($tight) $this->travelTo(Carbon::parse('2026-12-02 01:05:00','UTC'));
        $this->postJson($this->url('practice.finish',$s),['attempt_id'=>$a->id,'revision'=>$a->fresh()->practice_revision,'confirm'=>1])->assertRedirect();
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertRedirect();
        return [$s,$a->fresh()];
    }
    private function monitor(): ExamMonitoringService { return app(ExamMonitoringService::class); }
    private function monitorUrl(string $action,?ExamSession $s=null,?User $student=null,string $prefix='admin',array $query=[]): string
    {
        $params=$s?['session'=>$s->id]:[];
        if($student) $params['student']=$student->id;
        return route($prefix.'.exam-monitoring.'.$action,$params+$query);
    }
    private function dataFor(ExamSession $s,int $page=1): array
    { return $this->monitor()->snapshot($this->admin,$s->id,$page); }
    private function row(ExamSession $s): array
    { return collect($this->dataFor($s)['rows'])->firstWhere('student_id',$this->student->id); }
    private function finishPractice(ExamSession $s,ExamAttempt $a): void
    { $this->postJson($this->url('practice.finish',$s),['attempt_id'=>$a->id,'revision'=>$a->fresh()->practice_revision,'confirm'=>1])->assertRedirect(); }

    private function beat(ExamSession $s,ExamAttempt $a): \Illuminate\Testing\TestResponse
    { return $this->postJson($this->url('heartbeat',$s),['attempt_id'=>$a->id]); }
    private function actions(): ExamSecurityService { return app(ExamSecurityService::class); }
    private function extension(ExamAttempt $a,int $n=5): array
    { return ['expected_extra'=>(int)$a->extra_minutes,'minutes'=>$n,'reason'=>'Gangguan perangkat telah diperiksa','confirm'=>1]; }
    private function extend(ExamAttempt $a,int $n=5,?User $actor=null): ExamAttempt
    { return $this->actions()->extend($actor??$this->admin,$a->id,$this->extension($a,$n)); }
    private function manualBlock(ExamAttempt $a,?User $actor=null): ExamAttempt
    { return $this->actions()->manualBlock($actor??$this->admin,$a->id,$this->unblockData($a)); }
    public function test_heartbeat_requires_prepared_active_attempt(): void
    { [$s,$a]=$this->runPractice(false); $this->beat($s,$a)->assertStatus(409); $this->assertDatabaseCount('exam_attempt_heartbeats',0); }
    public function test_practice_heartbeat_does_not_change_revision(): void
    { [$s,$a]=$this->runPractice(); $this->beat($s,$a)->assertOk()->assertJsonPath('status','practice'); $this->assertSame($a->practice_revision,$a->fresh()->practice_revision); }
    public function test_main_heartbeat_safe_metadata(): void
    { [$s,$a]=$this->main(); $r=$this->beat($s,$a)->assertOk()->assertJsonPath('remaining_seconds',5400); $r->assertJsonMissingPath('binding_hash')->assertJsonMissingPath('browser_hash')->assertJsonMissingPath('answer'); $this->assertSame($a->main_revision,$a->fresh()->main_revision); }
    public function test_heartbeat_repeated_updates_single_row(): void
    { [$s,$a]=$this->main(); $this->beat($s,$a)->assertOk(); $this->tickAfter(20); $this->beat($s,$a)->assertOk(); $this->assertDatabaseCount('exam_attempt_heartbeats',1); $this->assertDatabaseHas('exam_attempt_heartbeats',['exam_attempt_id'=>$a->id,'seen_at'=>now('UTC')->format('Y-m-d H:i:s')]); }
    public function test_heartbeat_rejects_forged_identity_and_timestamp(): void
    { [$s,$a]=$this->main(); $this->postJson($this->url('heartbeat',$s),['attempt_id'=>$a->id+1])->assertStatus(409); $this->postJson($this->url('heartbeat',$s),['attempt_id'=>$a->id,'seen_at'=>'2027-01-01'])->assertUnprocessable(); }
    public function test_heartbeat_other_browser_denied(): void
    { [$s,$a]=$this->main(); $this->switchBrowser(Str::random(40)); $this->beat($s,$a)->assertForbidden(); }
    public function test_heartbeat_expired_denied(): void
    { [$s,$a]=$this->main(); $this->travelTo($a->main_deadline_at); $this->beat($s,$a)->assertStatus(409); }
    public function test_monitoring_signal_unobserved_recent_stale(): void
    { [$s,$a]=$this->main(); $this->assertSame('unobserved',$this->row($s)['connection']); $this->beat($s,$a)->assertOk(); $this->assertSame('recent',$this->row($s)['connection']); $this->tickAfter(76); $this->assertSame('stale',$this->row($s)['connection']); $this->assertSame(0,$a->fresh()->violation_total); }
    public function test_recovery_drops_old_binding_signal(): void
    { [$s,$a]=$this->main(); $this->beat($s,$a)->assertOk(); $new=Str::random(40); $ticket=$this->ticket($s,$new); $this->recovery()->decide($this->teacher,$ticket->id,$this->decision(),true); $this->assertSame('unobserved',$this->row($s)['connection']); $this->beat($s,$a)->assertForbidden(); $this->switchBrowser($new); $this->beat($s,$a)->assertOk(); $this->assertSame('recent',$this->row($s)['connection']); }
    public function test_manual_block_does_not_count_as_violation(): void
    { [$s,$a]=$this->main(); $f=$this->manualBlock($a); $this->assertNotNull($f->blocked_at); $this->assertSame(0,$f->violation_total); $this->assertSame($a->main_revision+1,$f->main_revision); $this->assertDatabaseHas('exam_security_events',['exam_attempt_id'=>$a->id,'kind'=>'manual_block','counted'=>false,'actor_id'=>$this->admin->id]); }
    public function test_manual_block_preserves_answers_and_denies_write(): void
    { [$s,$a]=$this->main(); $this->saveMain($s,$a,1,'item_01'); $f=$this->manualBlock($a->fresh()); $this->sendSync($s,$this->payload($f))->assertStatus(423); $this->assertSame(['item_01'],$this->snapshot($f)->first()->answer); $this->assertTrue($f->main_deadline_at->equalTo($a->main_deadline_at)); }
    public function test_heartbeat_allowed_while_manually_blocked(): void
    { [$s,$a]=$this->main(); $this->manualBlock($a); $this->beat($s,$a)->assertOk()->assertJsonPath('blocked',true); $this->assertSame('blocked',$this->row($s)['state']); }
    public function test_existing_unblock_works_after_manual_block(): void
    { [$s,$a]=$this->main(); $f=$this->manualBlock($a); $g=$this->actions()->unblock($this->teacher,$f->id,$this->unblockData($f)); $this->assertNull($g->blocked_at); $this->assertSame($f->security_epoch+1,$g->security_epoch); $this->assertSame(0,$g->violation_total); }
    public function test_unassigned_teacher_cannot_block_or_extend(): void
    { [$s,$a]=$this->main(); $other=User::factory()->for($this->school)->teacher()->create(); $this->actingAs($other)->postJson($this->staffSecurity('block',$a,'teacher'),$this->unblockData($a))->assertNotFound(); $this->postJson($this->staffSecurity('extend',$a,'teacher'),$this->extension($a))->assertNotFound(); }
    public function test_foreign_admin_cannot_extend(): void
    { [$s,$a]=$this->main(); $foreign=School::factory()->create(); $other=User::factory()->for($foreign)->admin()->create(); config(['cbt.school_code'=>$foreign->code]); $this->actingAs($other)->postJson($this->staffSecurity('extend',$a),$this->extension($a))->assertNotFound(); }
    public function test_extension_updates_deadline_not_answer_revision(): void
    { [$s,$a]=$this->main(); $f=$this->extend($a,5,$this->teacher); $this->assertSame(5,$f->extra_minutes); $this->assertSame($a->main_revision,$f->main_revision); $this->assertTrue($a->main_deadline_at->addMinutes(5)->equalTo($f->main_deadline_at)); $this->beat($s,$f)->assertOk()->assertJsonPath('remaining_seconds',5700); $this->assertDatabaseHas('exam_time_extensions',['exam_attempt_id'=>$a->id,'actor_id'=>$this->teacher->id,'minutes'=>5,'total_after'=>5]); }
    public function test_stale_extension_rejected_without_second_ledger_row(): void
    { [$s,$a]=$this->main(); $this->extend($a); $this->actingAs($this->admin)->postJson($this->staffSecurity('extend',$a),$this->extension($a))->assertStatus(409); $this->assertDatabaseCount('exam_time_extensions',1); }
    public function test_extension_rejects_invalid_input_and_session_budget(): void
    { [$s,$a]=$this->main(); $this->actingAs($this->admin)->postJson($this->staffSecurity('extend',$a),$this->extension($a,16))->assertUnprocessable(); $f=$this->extend($a,15); $f=$this->extend($f,15); $this->postJson($this->staffSecurity('extend',$f),$this->extension($f,1))->assertUnprocessable(); $this->assertSame(30,$a->fresh()->extra_minutes); }
    public function test_extension_cannot_take_reserved_next_exam_time(): void
    { [$s,$a]=$this->twoExams(true); $this->actingAs($this->admin)->postJson($this->staffSecurity('extend',$a),$this->extension($a,1))->assertUnprocessable(); $this->assertDatabaseCount('exam_time_extensions',0); }
    public function test_extension_after_deadline_rejected(): void
    { [$s,$a]=$this->main(); $this->travelTo($a->main_deadline_at); $this->actingAs($this->admin)->postJson($this->staffSecurity('extend',$a),$this->extension($a))->assertStatus(409); }
    public function test_minimum_elapsed_unchanged_after_extension(): void
    { $this->rule('minimum',30); [$s,$a]=$this->main(); $f=$this->extend($a); $this->assertSame(65*60,ExamSubmissionService::manualThreshold($f)); $this->travelTo($a->main_started_at->addMinutes(29)); $this->sendSubmit($s,$f)->assertUnprocessable()->assertJsonValidationErrors('submit'); $this->travelTo($a->main_started_at->addMinutes(30)); $this->sendSubmit($s,$f)->assertOk()->assertJsonPath('status','submitted'); }
    public function test_worker_uses_extended_deadline_and_preserves_block(): void
    { [$s,$a]=$this->main(); $f=$this->extend($a); $this->manualBlock($f); $this->travelTo($a->main_deadline_at); $this->artisan('cbt:finalize-exams')->assertExitCode(0); $this->assertSame('in_progress',$a->fresh()->status); $this->travelTo($f->main_deadline_at); $this->artisan('cbt:finalize-exams')->assertExitCode(0); $this->assertTrue($a->fresh()->submitted_at->equalTo($f->main_deadline_at)); $this->assertNotNull($a->fresh()->blocked_at); }
    public function test_audit_accepts_manual_block_and_extension(): void
    { [$s,$a]=$this->main(); $f=$this->extend($a); $this->manualBlock($f); $this->artisan('cbt:audit-exam-engine')->assertExitCode(0); }
    public function test_audit_rejects_tampered_extension_ledger(): void
    { [$s,$a]=$this->main(); $this->extend($a); DB::table('exam_time_extensions')->where('exam_attempt_id',$a->id)->update(['minutes'=>4]); $this->artisan('cbt:audit-exam-engine')->assertExitCode(1); }
    public function test_monitor_detail_shows_extension_without_binding_hash(): void
    { [$s,$a]=$this->main(); $this->extend($a); $this->beat($s,$a)->assertOk(); $this->actingAs($this->admin)->get($this->monitorUrl('participant',$s,$this->student))->assertOk()->assertSee('Riwayat tambahan waktu')->assertSee('Gangguan perangkat telah diperiksa')->assertDontSee('binding_hash'); }
}