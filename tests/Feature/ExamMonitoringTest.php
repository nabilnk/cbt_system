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

class ExamMonitoringTest extends TestCase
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

    public function test_admin_lists_scheduled_sessions_not_drafts(): void
    {
        $this->publishPackage(); $s=$this->save();
        $this->actingAs($this->admin)->get($this->monitorUrl('index'))->assertOk()->assertDontSee($this->monitorUrl('show',$s));
        $s=$this->sessions->schedule($this->admin,$s->id,$this->scheduleData($s));
        $this->get($this->monitorUrl('index'))->assertOk()->assertSee($this->monitorUrl('show',$s));
    }
    public function test_assigned_teacher_can_list_view_poll_and_view_detail(): void
    {
        $s=$this->scheduled(); $this->actingAs($this->teacher);
        $this->get($this->monitorUrl('index',null,null,'teacher'))->assertOk()->assertSee($this->monitorUrl('show',$s,null,'teacher'));
        $this->get($this->monitorUrl('show',$s,null,'teacher'))->assertOk();
        $this->getJson($this->monitorUrl('poll',$s,null,'teacher'))->assertOk()->assertJsonPath('total',1);
        $this->get($this->monitorUrl('participant',$s,$this->student,'teacher'))->assertOk();
    }
    public function test_unassigned_teacher_cannot_access_any_session_endpoint(): void
    {
        $s=$this->scheduled(); $other=User::factory()->for($this->school)->teacher()->create(); $this->actingAs($other);
        $this->get($this->monitorUrl('index',null,null,'teacher'))->assertOk()->assertDontSee($this->monitorUrl('show',$s,null,'teacher'));
        $this->getJson($this->monitorUrl('show',$s,null,'teacher'))->assertNotFound();
        $this->getJson($this->monitorUrl('poll',$s,null,'teacher'))->assertNotFound();
        $this->getJson($this->monitorUrl('participant',$s,$this->student,'teacher'))->assertNotFound();
    }
    public function test_student_cannot_open_staff_monitoring_routes(): void
    {
        $s=$this->scheduled();
        foreach(['admin','teacher'] as $prefix){
            $this->getJson($this->monitorUrl('index',null,null,$prefix))->assertForbidden();
            $this->getJson($this->monitorUrl('poll',$s,null,$prefix))->assertForbidden();
            $this->getJson($this->monitorUrl('participant',$s,$this->student,$prefix))->assertForbidden();
        }
    }
    public function test_foreign_school_staff_cannot_list_or_access_session(): void
    {
        $s=$this->scheduled(); $foreign=School::factory()->create();
        $admin=User::factory()->for($foreign)->admin()->create(); config(['cbt.school_code'=>$foreign->code]); $this->actingAs($admin);
        $this->get($this->monitorUrl('index'))->assertOk()->assertDontSee($this->monitorUrl('show',$s));
        $this->getJson($this->monitorUrl('show',$s))->assertNotFound();
        $this->getJson($this->monitorUrl('poll',$s))->assertNotFound();
        $this->getJson($this->monitorUrl('participant',$s,$this->student))->assertNotFound();
    }
    public function test_non_roster_student_cannot_be_accessed_by_detail_id(): void
    {
        $s=$this->scheduled(); $other=$this->studentIn($this->classId);
        $this->actingAs($this->admin)->getJson($this->monitorUrl('participant',$s,$other))->assertNotFound();
    }
    public function test_roster_includes_students_without_grant_or_attempt(): void
    {
        $this->studentIn($this->classId); $s=$this->scheduled(); $data=$this->dataFor($s);
        $this->assertSame(2,$data['total']); $this->assertSame(2,$data['summary']['not_started']);
        $this->assertSame(2,array_sum($data['summary'])); $this->assertFalse($this->row($s)['admitted']);
        $this->assertNull($this->row($s)['last_activity_at']);
    }
    public function test_admission_without_preparation_is_not_started_with_admitted_flag(): void
    {
        [$s,$g]=$this->granted(); $r=$this->row($s);
        $this->assertSame('not_started',$r['state']); $this->assertTrue($r['admitted']);
        $this->assertNotNull($r['last_activity_at']); $this->assertDatabaseCount('exam_attempts',0);
    }
    public function test_prepared_attempt_has_no_running_countdown(): void
    {
        [$s,$a]=$this->runPractice(false); $r=$this->row($s);
        $this->assertSame('prepared',$r['state']); $this->assertNull($r['current']['remaining_seconds']);
    }
    public function test_practice_counts_saved_practice_answers_only(): void
    {
        [$s,$a]=$this->runPractice(); $q=$a->examVersion->practiceAssignments()->firstOrFail()->question_version_id;
        $this->postJson(route('student.exam-sessions.practice.answer',[$s->id,$q]),['attempt_id'=>$a->id,'revision'=>$a->practice_revision,'answer'=>'item_01'])->assertRedirect();
        $r=$this->row($s); $this->assertSame('practice',$r['state']); $this->assertSame(300,$r['current']['remaining_seconds']);
        $this->assertSame(1,$r['current']['answered']); $this->assertSame(1,$r['current']['total']); $this->assertSame(0,$r['completed_exams']);
        $this->travelTo($a->practice_deadline_at); $this->assertSame('due',$this->row($s)['state']);
        $this->artisan('cbt:finalize-exams')->assertExitCode(0); $this->assertSame('practice_completed',$this->row($s)['state']);
    }
    public function test_completed_practice_is_not_completed_exam(): void
    {
        [$s,$a]=$this->completePractice(); $r=$this->row($s);
        $this->assertSame('practice_completed',$r['state']); $this->assertSame(0,$r['completed_exams']);
        $this->assertNull($r['current']['remaining_seconds']);
    }
    public function test_main_counts_answers_flags_and_remaining_time(): void
    {
        [$s,$a]=$this->main(); $this->sendSync($s,$this->payload($a,'item_01',true))->assertOk(); $this->tickAfter(60);
        $r=$this->row($s); $this->assertSame('in_progress',$r['state']); $this->assertSame(5340,$r['current']['remaining_seconds']);
        $this->assertSame(1,$r['current']['answered']); $this->assertSame(1,$r['current']['flagged']);
        $this->assertSame(1,$r['current']['total']);
    }
    public function test_due_main_is_not_complete_until_worker_commits(): void
    {
        [$s,$a]=$this->main(); $this->travelTo($a->main_deadline_at); $r=$this->row($s);
        $this->assertSame('due',$r['state']); $this->assertSame(0,$r['current']['remaining_seconds']);
        $this->assertSame(0,$r['completed_exams']); $this->assertSame('in_progress',$a->fresh()->status);
    }
    public function test_blocked_state_and_security_counter_visible(): void
    {
        [$s,$a]=$this->blocked(); $r=$this->row($s);
        $this->assertSame('blocked',$r['state']); $this->assertTrue($r['current']['blocked']);
        $this->assertSame(1,$r['violations']); $this->assertSame(0,$r['completed_exams']);
    }

    public function test_compact_monitor_filters_projects_detail_and_rejects_duplicate_inline_unblock(): void
    {
        [$session, $attempt] = $this->blocked();
        $before = $attempt->fresh();
        $this->actingAs($this->admin);

        $query = ['roster' => 1, 'q' => $this->student->nisn, 'violations' => 1];
        $url = $this->monitorUrl('poll', $session, null, 'admin', $query);
        $poll = $this->getJson($url)->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('rows.0.last_violation', 'Keluar layar penuh');
        $this->getJson($this->monitorUrl('poll', $session, null, 'admin', ['roster' => 1, 'q' => 'Tidak Ada']))
            ->assertOk()->assertJsonPath('total', 0);
        $this->get($this->monitorUrl('participant', $session, $this->student, 'admin', ['panel' => 1]))
            ->assertOk()->assertSee('Keluar layar penuh')->assertDontSee('data-testid="staff-sidebar"', false);

        $action = $poll->json('rows.0.unblock_url');
        $payload = ['epoch' => $before->security_epoch, 'reason' => 'Verifikasi peserta', 'confirm' => 1];
        $headers = ['X-CBT-Monitoring' => '1'];
        $this->postJson($action, $payload, $headers)->assertOk();
        $this->postJson($action, $payload, $headers)->assertConflict();
        $this->getJson($url)->assertOk()->assertJsonPath('rows.0.unblock_url', null);
        $this->assertEquals($before->main_deadline_at, $attempt->fresh()->main_deadline_at);
        $this->assertSame(1, DB::table('exam_security_events')->where('exam_attempt_id', $attempt->id)
            ->where('kind', 'unblock')->count());
    }
    public function test_worker_completes_blocked_attempt_without_historic_live_block(): void
    {
        [$s,$a]=$this->blocked(); $this->travelTo($a->main_deadline_at);
        $this->assertSame('due',$this->row($s)['state']); $this->artisan('cbt:finalize-exams')->assertExitCode(0);
        $r=$this->row($s); $this->assertSame('completed',$r['state']); $this->assertNull($r['current']); $this->assertSame(1,$r['violations']);
    }
    public function test_manual_submission_marks_one_exam_complete(): void
    {
        [$s,$a]=$this->main(); $this->sendSubmit($s,$a)->assertOk(); $r=$this->row($s);
        $this->assertSame('completed',$r['state']); $this->assertSame(1,$r['completed_exams']); $this->assertNull($r['current']);
    }
    public function test_first_submission_does_not_complete_two_exam_session(): void
    {
        [$s,$a]=$this->twoExams(); $this->sendSubmit($s,$a)->assertOk(); $r=$this->row($s);
        $this->assertSame('next_exam',$r['state']); $this->assertSame(1,$r['completed_exams']); $this->assertSame(2,$r['total_exams']);
        $this->assertSame(2,$r['current']['position']); $this->assertNull($r['current']['attempt_id']);
    }
    public function test_two_exam_session_completed_only_after_both_terminal(): void
    {
        [$s,$a]=$this->twoExams(); $this->sendSubmit($s,$a)->assertOk(); $this->prepared($s);
        $b=ExamAttempt::query()->where('id','!=',$a->id)->sole();
        $this->postJson($this->url('practice.start',$s),$this->startData($b))->assertRedirect(); $this->finishPractice($s,$b);
        $this->postJson($this->url('main.start',$s),$this->startData($b))->assertRedirect();
        $this->sendSubmit($s,$b->fresh())->assertOk(); $r=$this->row($s);
        $this->assertSame('completed',$r['state']); $this->assertSame(2,$r['completed_exams']);
    }
    public function test_closed_session_without_attempt_is_not_falsely_submitted(): void
    {
        $s=$this->scheduled(); $this->travelTo($s->ends_at); $data=$this->dataFor($s);
        $this->assertSame('ended',$data['window']); $this->assertSame('closed',$this->row($s)['state']);
        $this->assertSame(0,$data['summary']['completed']); $this->assertDatabaseCount('exam_attempts',0);
    }
    public function test_activity_uses_server_recorded_time_and_school_timezone(): void
    {
        [$s,$a]=$this->main(); $this->tickAfter(90); $this->sendSync($s,$this->payload($a))->assertOk(); $r=$this->row($s);
        $this->assertSame('2026-12-02T01:01:30+00:00',$r['last_activity_at']);
        $this->assertSame('02/12/2026 08:01:30',$r['last_activity_label']);
        $this->tickAfter(120); $this->assertSame($r['last_activity_at'],$this->row($s)['last_activity_at']);
        $this->assertSame('in_progress',$this->row($s)['state']);
    }
    public function test_detail_includes_security_and_recovery_history_without_hashes(): void
    {
        [$s,$a]=$this->main(); $this->report($s,$a)->assertOk();
        $new=Str::random(40); $this->ticket($s,$new);
        $detail=$this->monitor()->participant($this->teacher,$s->id,$this->student->id);
        $this->assertSame('fullscreen_exit',$detail['events'][0]['kind']); $this->assertSame('pending',$detail['recoveries'][0]['status']);
        $this->assertArrayNotHasKey('from_browser_hash',$detail['recoveries'][0]);
        $this->actingAs($this->teacher)->get($this->monitorUrl('participant',$s,$this->student,'teacher'))->assertOk()->assertSee('Keluar layar penuh')->assertSee('Menunggu');
    }
    public function test_poll_is_private_and_explicitly_projects_only_safe_metadata(): void
    {
        [$s,$a,$g]=$this->main(); $this->sendSync($s,$this->payload($a,'item_01'))->assertOk();
        $r=$this->actingAs($this->admin)->getJson($this->monitorUrl('poll',$s))->assertOk()
            ->assertJsonPath('rows.0.current.answered',1)->assertJsonMissingPath('rows.0.exams')->assertJsonMissingPath('rows.0.current.answer');
        $this->assertStringContainsString('no-store',$r->headers->get('Cache-Control'));
        foreach(['item_01','scoring_config','correct_option_keys','option_order','browser_hash','token_hash',$g->browser_hash] as $secret) $this->assertStringNotContainsString($secret,$r->getContent());
        $this->assertSame($this->monitorUrl('participant',$s,$this->student),$r->json('rows.0.detail_url'));
    }
    public function test_monitoring_queries_do_not_modify_exam_tables(): void
    {
        [$s,$a]=$this->main(); $this->sendSync($s,$this->payload($a))->assertOk();
        $tables=['exam_session_admissions','exam_attempts','exam_attempt_questions','exam_practice_answers','exam_security_events','exam_main_sync_receipts'];
        $before=[]; foreach($tables as $table) $before[$table]=DB::table($table)->orderBy('id')->get()->toJson();
        $this->dataFor($s); $this->monitor()->participant($this->admin,$s->id,$this->student->id);
        foreach($tables as $table) $this->assertSame($before[$table],DB::table($table)->orderBy('id')->get()->toJson());
    }
    public function test_pagination_summary_covers_entire_roster_not_only_page(): void
    {
        for($i=0;$i<50;$i++) $this->studentIn($this->classId);
        $s=$this->scheduled(); $first=$this->dataFor($s); $second=$this->dataFor($s,2);
        $this->assertSame(51,$first['total']); $this->assertSame(51,$second['summary']['not_started']);
        $this->assertCount(50,$first['rows']); $this->assertCount(1,$second['rows']); $this->assertSame(2,$first['last_page']);
        $this->assertEmpty(array_intersect(array_column($first['rows'],'student_id'),array_column($second['rows'],'student_id')));
        $this->actingAs($this->admin)->getJson($this->monitorUrl('poll',$s,null,'admin',['page'=>0]))->assertUnprocessable();
    }
    public function test_missing_active_deadline_is_inconsistent_not_completed(): void
    {
        [$s,$a]=$this->main(); DB::table('exam_attempts')->where('id',$a->id)->update(['main_deadline_at'=>null]);
        $r=$this->row($s); $this->assertSame('inconsistent',$r['state']); $this->assertSame(0,$r['completed_exams']);
    }
}
