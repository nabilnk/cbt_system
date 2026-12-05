<?php
namespace Tests\Feature;

use App\Models\{ExamPackage, ExamPeriod, ExamSession, ExamSessionAdmission, ExamAttempt, ExamAdmissionRecovery, ExamPracticeAnswer, ExamAttemptQuestion, ExamMainSyncReceipt, ExamSecurityEvent, QuestionMedia, ExamVersion, Question, QuestionVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService, ExamQuestionService, ExamPracticeService, ExamSessionService, ExamLifecycleService, ExamAdmissionService, ExamAttemptService, ExamRecoveryService, PracticeEngineService, MainExamEngineService, ExamSecurityService};
use App\Services\Questions\{QuestionBankService, ObjectiveQuestionService, WrittenQuestionService, QuestionPublicationService, DraftRevision, RichDocumentService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ExamSecurityTest extends TestCase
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
    public function test_main_page_has_fullscreen_gate_and_published_tolerance(): void
    {
        $this->tolerance(4); [$s,$a]=$this->main();
        $this->get($this->url('main',$s))->assertOk()->assertSee('Masuk Fullscreen')->assertSee('data-security-required="1"',false)
            ->assertSee($this->securityUrl($s))->assertSee('data-tolerance="4"',false);
        $this->assertSame(0,$a->violation_total); $this->assertDatabaseCount('exam_security_events',0);
    }
    public function test_first_report_is_counted_and_uses_server_time(): void
    {
        [$s,$a]=$this->main(); $this->report($s,$a)->assertOk()->assertJsonPath('total',1)->assertJsonPath('cycle',1)->assertJsonPath('blocked',false);
        $e=ExamSecurityEvent::query()->sole(); $this->assertTrue($e->counted); $this->assertSame($this->student->id,(int)$e->actor_id);
        $this->assertSame('2026-12-02 01:00:00',$e->occurred_at->format('Y-m-d H:i:s')); $this->assertSame(1,$a->fresh()->main_revision);
    }
    public function test_same_event_id_replayed_without_increment(): void
    {
        [$s,$a]=$this->main(); $d=$this->eventData($a);
        $this->postJson($this->securityUrl($s),$d)->assertOk(); $this->tickAfter(5);
        $this->postJson($this->securityUrl($s),$d)->assertOk()->assertJsonPath('replayed',true)->assertJsonPath('total',1);
        $this->assertDatabaseCount('exam_security_events',1);
    }
    public function test_event_id_reuse_with_different_kind_is_rejected(): void
    {
        [$s,$a]=$this->main(); $d=$this->eventData($a); $this->postJson($this->securityUrl($s),$d)->assertOk();
        $this->postJson($this->securityUrl($s),array_replace($d,['kind'=>'visibility_hidden']))->assertStatus(409);
        $this->assertSame(1,$a->fresh()->violation_total);
    }
    public function test_clustered_fullscreen_and_visibility_are_deduplicated(): void
    {
        [$s,$a]=$this->main(); $this->report($s,$a)->assertOk(); $this->tickAfter(1);
        $this->report($s,$a,'visibility_hidden')->assertOk()->assertJsonPath('counted',false)->assertJsonPath('total',1);
        $this->assertDatabaseCount('exam_security_events',2); $this->assertSame(1,ExamSecurityEvent::query()->where('counted',true)->count());
    }
    public function test_suppressed_event_retry_never_becomes_counted(): void
    {
        [$s,$a]=$this->main(); $this->report($s,$a)->assertOk(); $d=$this->eventData($a,'visibility_hidden');
        $this->postJson($this->securityUrl($s),$d)->assertOk()->assertJsonPath('counted',false); $this->tickAfter(4);
        $this->postJson($this->securityUrl($s),$d)->assertOk()->assertJsonPath('counted',false)->assertJsonPath('total',1);
    }
    public function test_boundary_three_seconds_counts_new_report(): void
    {
        [$s,$a]=$this->main(); $this->report($s,$a)->assertOk(); $this->tickAfter(3);
        $this->report($s,$a,'visibility_hidden')->assertOk()->assertJsonPath('total',2)->assertJsonPath('blocked',false);
    }
    public function test_tolerance_two_blocks_third_not_second(): void
    {
        [$s,$a]=$this->main(); $this->report($s,$a)->assertOk(); $this->tickAfter(4);
        $this->report($s,$a)->assertOk()->assertJsonPath('blocked',false); $this->tickAfter(4);
        $this->report($s,$a)->assertOk()->assertJsonPath('blocked',true)->assertJsonPath('cycle',3);
        $f=$a->fresh(); $this->assertSame('in_progress',$f->status); $this->assertNotNull($f->blocked_at);
        $this->assertSame(2,$f->main_revision); $this->assertNull($f->submitted_at);
    }
    public function test_zero_tolerance_blocks_first_and_more_events_do_not_increment(): void
    {
        [$s,$a]=$this->blocked(); $this->tickAfter(5);
        $this->report($s,$a)->assertOk()->assertJsonPath('total',1)->assertJsonPath('blocked',true);
        $this->assertDatabaseCount('exam_security_events',1);
    }
    public function test_block_hides_questions_and_keeps_deadline(): void
    {
        [$s,$a]=$this->blocked(); $this->tickAfter(30);
        $r=$this->viewMain($s); $this->assertNull($r['question']); $this->assertTrue($r['security']['blocked']);
        $this->assertSame(5370,$r['remaining_seconds']); $this->get($this->url('main',$s))->assertOk()->assertSee('Akses ujian diblokir')->assertDontSee('Pertanyaan contoh.');
        $this->assertTrue($a->main_deadline_at->equalTo($a->fresh()->main_deadline_at));
    }
    public function test_block_rejects_manual_sync_and_start_retry(): void
    {
        [$s,$a]=$this->blocked();
        $this->postJson($this->answerUrl($s,1),$this->answerData($a,'item_01'))->assertStatus(423);
        $this->sendSync($s,$this->payload($a))->assertStatus(423);
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertStatus(423);
        $this->assertNull($this->snapshot($a)->sole()->answer);
    }
    public function test_block_rejects_media_before_lookup(): void
    {
        [$s,$a]=$this->blocked(); $q=$this->snapshot($a)->sole();
        $this->getJson(route('student.exam-sessions.main.media',[$s->id,$q->question_version_id,999]))->assertStatus(423);
    }
    public function test_block_rejects_receipt_replay_and_preserves_answer_flag_position(): void
    {
        $this->tolerance(0); $this->mainTypes(['single_choice','single_choice']); [$s,$a]=$this->main();
        $d=$this->payload($a,'item_01',true,'go',2); $this->sendSync($s,$d)->assertOk();
        $this->report($s,$a)->assertOk()->assertJsonPath('blocked',true); $this->sendSync($s,$d)->assertStatus(423);
        $this->assertSame(2,$a->fresh()->current_position); $this->assertSame(['item_01'],$this->snapshot($a)[0]->answer);
        $this->assertTrue($this->snapshot($a)[0]->flagged); $this->assertDatabaseCount('exam_main_sync_receipts',1);
    }
    public function test_report_strict_payload_and_network_not_violation(): void
    {
        [$s,$a]=$this->main(); $d=$this->eventData($a);
        $this->postJson($this->securityUrl($s),array_replace($d,['kind'=>'offline']))->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->postJson($this->securityUrl($s),$d+['count'=>99])->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->postJson($this->securityUrl($s),array_replace($d,['event_id'=>'invalid']))->assertUnprocessable()->assertJsonValidationErrors('event_id');
        $this->assertDatabaseCount('exam_security_events',0);
    }
    public function test_report_wrong_attempt_and_before_main_rejected(): void
    {
        [$s,$a]=$this->main(false); $this->report($s,$a)->assertStatus(409);
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertRedirect();
        $this->postJson($this->securityUrl($s),array_replace($this->eventData($a->fresh()),['attempt_id'=>$a->id+1]))->assertStatus(409);
        $this->assertDatabaseCount('exam_security_events',0);
    }
    public function test_report_exact_deadline_rejected(): void
    {
        [$s,$a]=$this->main(); $this->travelTo(Carbon::parse('2026-12-02 02:30:00','UTC'));
        $this->report($s,$a)->assertStatus(409); $this->assertDatabaseCount('exam_security_events',0);
    }
    public function test_wrong_browser_other_student_and_staff_cannot_report(): void
    {
        [$s,$a]=$this->main(); $this->switchBrowser(Str::random(40)); $this->report($s,$a)->assertForbidden();
        $this->switchBrowser($this->browser); $this->actingAs($this->studentIn($this->classId)); $this->report($s,$a)->assertNotFound();
        $this->actingAs($this->admin); $this->report($s,$a)->assertForbidden(); $this->assertDatabaseCount('exam_security_events',0);
    }
    public function test_admin_can_unblock_and_audit_without_resetting_clock(): void
    {
        [$s,$a]=$this->blocked(); $this->tickAfter(10); $this->actingAs($this->admin);
        $this->get($this->staffSecurity('index'))->assertOk()->assertSee($this->student->name);
        $this->get($this->staffSecurity('show',$a))->assertOk()->assertSee('Buka Blokir');
        $this->postJson($this->staffSecurity('unblock',$a),$this->unblockData($a))->assertRedirect($this->staffSecurity('show',$a));
        $f=$a->fresh(); $this->assertNull($f->blocked_at); $this->assertSame(1,$f->violation_total); $this->assertSame(0,$f->violation_cycle);
        $this->assertSame(1,$f->security_epoch); $this->assertSame($a->main_revision+1,$f->main_revision);
        $this->assertTrue($a->main_deadline_at->equalTo($f->main_deadline_at)); $this->assertSame('in_progress',$f->status);
        $e=ExamSecurityEvent::query()->where('kind','unblock')->sole(); $this->assertSame($this->admin->id,(int)$e->actor_id);
        $this->assertSame('Identitas dan kondisi diperiksa',$e->reason);
    }
    public function test_assigned_teacher_can_unblock_unassigned_cannot_view_or_unblock(): void
    {
        [$s,$a]=$this->blocked(); $other=User::factory()->for($this->school)->teacher()->create(); $this->actingAs($other);
        $this->get($this->staffSecurity('index',null,'teacher'))->assertOk()->assertDontSee($this->staffSecurity('show',$a,'teacher'));
        $this->get($this->staffSecurity('show',$a,'teacher'))->assertNotFound();
        $this->postJson($this->staffSecurity('unblock',$a,'teacher'),$this->unblockData($a))->assertNotFound();
        $this->actingAs($this->teacher); $this->postJson($this->staffSecurity('unblock',$a,'teacher'),$this->unblockData($a))->assertRedirect();
        $this->assertNull($a->fresh()->blocked_at);
    }
    public function test_foreign_school_staff_and_student_cannot_unblock(): void
    {
        [$s,$a]=$this->blocked(); $this->postJson($this->staffSecurity('unblock',$a),$this->unblockData($a))->assertForbidden();
        $school=School::factory()->create(); $admin=User::factory()->for($school)->admin()->create();
        config(['cbt.school_code'=>$school->code]); $this->actingAs($admin);
        $this->get($this->staffSecurity('show',$a))->assertNotFound();
        $this->postJson($this->staffSecurity('unblock',$a),$this->unblockData($a))->assertNotFound();
        $this->assertNotNull($a->fresh()->blocked_at);
    }
    public function test_unblock_requires_reason_confirmation_and_current_epoch(): void
    {
        [$s,$a]=$this->blocked(); $this->actingAs($this->admin); $u=$this->staffSecurity('unblock',$a);
        $this->postJson($u,['epoch'=>0,'confirm'=>1])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($u,['epoch'=>0,'reason'=>'Alasan'])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->postJson($u,array_replace($this->unblockData($a),['epoch'=>1]))->assertStatus(409);
        $this->postJson($u,$this->unblockData($a))->assertRedirect(); $this->postJson($u,$this->unblockData($a))->assertStatus(409);
        $this->assertDatabaseCount('exam_security_events',2);
    }
    public function test_unblock_after_deadline_rejected(): void
    {
        [$s,$a]=$this->blocked(); $this->travelTo(Carbon::parse('2026-12-02 02:30:00','UTC')); $this->actingAs($this->admin);
        $this->postJson($this->staffSecurity('unblock',$a),$this->unblockData($a))->assertStatus(409);
        $this->assertNotNull($a->fresh()->blocked_at);
    }
    public function test_old_epoch_and_old_answer_revision_rejected_after_unblock(): void
    {
        [$s,$a]=$this->blocked(); $event=$this->eventData($a); $old=$this->payload($a); $this->actingAs($this->admin);
        $this->postJson($this->staffSecurity('unblock',$a),$this->unblockData($a))->assertRedirect(); $this->actingAs($this->student);
        $this->postJson($this->securityUrl($s),$event)->assertStatus(409); $this->sendSync($s,$old)->assertStatus(409);
        $this->sendSync($s,$this->payload($a->fresh()))->assertOk(); $this->report($s,$a)->assertOk()->assertJsonPath('total',2)->assertJsonPath('cycle',1)->assertJsonPath('blocked',true);
    }
    public function test_recovery_does_not_clear_block_or_grant_old_browser_access(): void
    {
        [$s,$a]=$this->blocked(); $new=Str::random(40); $this->tickAfter(4);
        $r=$this->ticket($s,$new); $this->recovery()->decide($this->teacher,$r->id,$this->decision(),true);
        $this->getJson($this->url('main',$s))->assertForbidden(); $this->switchBrowser($new);
        $this->get($this->url('main',$s))->assertOk()->assertSee('Akses ujian diblokir')->assertDontSee('Pertanyaan contoh.');
        $this->sendSync($s,$this->payload($a->fresh()))->assertStatus(423);
        $this->assertSame(1,$a->fresh()->violation_total);
    }
    public function test_event_failure_rolls_back_block_and_counter(): void
    {
        $this->tolerance(0); [$s,$a]=$this->main();
        ExamSecurityEvent::creating(fn()=>throw new \RuntimeException('Injected security failure'));
        try { app(ExamSecurityService::class)->report($this->student,$s->id,$this->browser,self::DESKTOP,$this->eventData($a)); $this->fail('Expected rollback'); }
        catch(\RuntimeException $e){ $this->assertSame('Injected security failure',$e->getMessage()); }
        $f=$a->fresh(); $this->assertSame(0,$f->violation_total); $this->assertNull($f->blocked_at); $this->assertSame(1,$f->main_revision);
        $this->assertDatabaseCount('exam_security_events',0);
    }
}