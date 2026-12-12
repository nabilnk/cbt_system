<?php
namespace Tests\Feature;

use App\Models\{ExamPackage, ExamPeriod, ExamSession, ExamSessionAdmission, ExamAttempt, ExamAdmissionRecovery, ExamPracticeAnswer, ExamAttemptQuestion, QuestionMedia, ExamVersion, Question, QuestionVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService, ExamQuestionService, ExamPracticeService, ExamSessionService, ExamLifecycleService, ExamAdmissionService, ExamAttemptService, ExamRecoveryService, PracticeEngineService, MainExamEngineService};
use App\Services\Questions\{QuestionBankService, ObjectiveQuestionService, WrittenQuestionService, QuestionPublicationService, DraftRevision, RichDocumentService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MainExamEngineTest extends TestCase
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

    public function test_question_fragment_reuses_authorized_attempt_and_excludes_full_layout(): void
    {
        [$session,$attempt] = $this->main();
        $url = route('student.exam-sessions.main.fragment', [$session,1]);
        $response = $this->getJson($url)->assertOk()->assertJsonPath('attempt_id',$attempt->id)
            ->assertJsonPath('revision',$attempt->main_revision)->assertJsonPath('position',1);
        $this->assertStringContainsString('x-ref="answerForm"', $response->json('html'));
        $this->assertStringNotContainsString('examAutosave', $response->json('html'));
        foreach (['weight_points','normalized_credit','scoring_config','is_correct','correct_answer'] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
        $this->switchBrowser(str_repeat('S',40));
        $this->getJson($url)->assertForbidden();
        $this->actingAs($this->studentIn($this->classId))->getJson($url)->assertNotFound();
    }

    public function test_flexible_main_started_at_2330_keeps_deadline_after_window_and_token_expiry(): void
    {
        $this->publishPackage();
        $session = $this->save(['timing_mode'=>'flexible','starts_at'=>'2026-12-02','ends_at'=>'2026-12-02']);
        $session = $this->sessions->schedule($this->admin,$session->id,$this->scheduleData($session));
        $this->travelTo(Carbon::parse('2026-12-02 16:24:00','UTC'));
        $token = $this->issue($session)['token'];
        $this->admit($session,$token);
        $this->prepared($session);
        $attempt = ExamAttempt::query()->sole();
        $this->postJson($this->url('practice.start',$session),$this->startData($attempt))->assertRedirect();
        $this->postJson($this->url('practice.finish',$session),$this->startData($attempt) + ['revision'=>$attempt->fresh()->practice_revision])->assertRedirect();
        $this->travelTo(Carbon::parse('2026-12-02 16:30:00','UTC'));
        $this->postJson($this->url('main.start',$session),$this->startData($attempt))->assertRedirect($this->url('main',$session));
        $deadline = $attempt->fresh()->main_deadline_at;
        $this->assertSame('2026-12-03 01:00:00',$deadline->setTimezone('Asia/Jakarta')->format('Y-m-d H:i:s'));
        $this->travelTo(Carbon::parse('2026-12-02 17:01:00','UTC'));
        $this->assertFalse($this->viewMain($session)['expired']);
        $this->assertSame(3540,$this->viewMain($session)['remaining_seconds']);
        $this->actingAs($this->admin)->getJson(route('admin.exam-monitoring.poll', ['session'=>$session->id,'roster'=>1]))
            ->assertOk()->assertJsonPath('window','ended')->assertJsonPath('rows.0.state','in_progress')
            ->assertJsonPath('rows.0.current.remaining_seconds',3540);
        $this->actingAs($this->student);
        $newBrowser = str_repeat('R',40);
        $ticket = $this->ticket($session,$newBrowser);
        $this->recovery()->decide($this->admin,$ticket->id,$this->decision(),true);
        $this->assertSame(3540, $this->mainEngine()->show($this->student,$session->id,$newBrowser,self::DESKTOP)['remaining_seconds']);
        $this->travelTo($deadline);
        $finalizer = app(\App\Services\Exams\ExamSubmissionService::class);
        $this->assertSame('main',$finalizer->finalizeDue($this->school->id,$attempt->id));
        $this->assertNull($finalizer->finalizeDue($this->school->id,$attempt->id));
    }

    public function test_flexible_prepared_attempt_cannot_start_at_window_boundary(): void
    {
        $this->publishPackage();
        $session = $this->save(['timing_mode'=>'flexible','starts_at'=>'2026-12-02','ends_at'=>'2026-12-02']);
        $session = $this->sessions->schedule($this->admin,$session->id,$this->scheduleData($session));
        $this->travelTo($session->ends_at->subMinute());
        $this->admit($session,$this->issue($session)['token']);
        $this->prepared($session);
        $attempt = ExamAttempt::query()->sole();
        $this->travelTo($session->ends_at);
        $this->postJson($this->url('main.start',$session),$this->startData($attempt))->assertUnprocessable();
        $this->assertNull($attempt->fresh()->main_started_at);
    }

    public function test_withdrawing_a_flexible_prepared_participant_keeps_admission_and_attempt_history(): void
    {
        $this->publishPackage();
        $session = $this->save(['timing_mode'=>'flexible','starts_at'=>'2026-12-02','ends_at'=>'2026-12-02']);
        $session = $this->sessions->schedule($this->admin,$session->id,$this->scheduleData($session));
        $this->travelTo($session->starts_at);
        $this->admit($session,$this->issue($session)['token']);
        $this->prepared($session);
        $this->sessions->removeParticipant($this->admin,$session->id,$this->student->id,null);
        $this->assertSame(0,$session->participants()->count());
        $this->assertDatabaseCount('exam_attempts',1);
        $this->assertDatabaseCount('exam_session_admissions',1);
        $this->assertDatabaseHas('exam_enrollment_events',['exam_session_id'=>$session->id,'student_id'=>$this->student->id,'action'=>'removed']);
        $this->getJson($this->url('preparation',$session))->assertNotFound();
    }

    public function test_overlapping_flexible_sessions_do_not_allow_two_active_main_attempts(): void
    {
        $packages = [$this->publishPackage(),$this->publishPackage($this->package())];
        $sessions = [];
        foreach ($packages as $index=>$package) {
            $session = $this->save(['code'=>'FLEX-'.($index + 1),'timing_mode'=>'flexible',
                'starts_at'=>'2026-12-02','ends_at'=>'2026-12-03','version_refs'=>[$this->versionRef($package)]]);
            $sessions[] = $this->sessions->schedule($this->admin,$session->id,$this->scheduleData($session));
        }
        $this->travelTo($sessions[0]->starts_at);
        $attempts = [];
        foreach ($sessions as $session) {
            $this->admit($session,$this->issue($session)['token']);
            $this->prepared($session);
            $attempt = ExamAttempt::query()->where('exam_session_id',$session->id)->sole();
            $this->postJson($this->url('practice.start',$session),$this->startData($attempt))->assertRedirect();
            $this->postJson($this->url('practice.finish',$session),$this->startData($attempt) + ['revision'=>$attempt->fresh()->practice_revision])->assertRedirect();
            $attempts[] = $attempt;
        }
        $this->postJson($this->url('main.start',$sessions[0]),$this->startData($attempts[0]))->assertRedirect();
        $this->postJson($this->url('main.start',$sessions[1]),$this->startData($attempts[1]))->assertConflict();
        $this->assertNull($attempts[1]->fresh()->main_started_at);
        $this->assertSame(1,ExamAttempt::query()->where('status',ExamAttempt::IN_PROGRESS)->count());
    }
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
    public function test_main_requires_completed_practice_and_never_starts_from_get(): void
    {
        [$s,$a]=$this->runPractice(false);
        $this->getJson($this->url('main',$s))->assertStatus(409);
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertStatus(409);
        $this->postJson($this->url('practice.start',$s),$this->startData($a))->assertRedirect();
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertStatus(409);
        $this->assertNull($a->fresh()->main_started_at); $this->assertDatabaseCount('exam_attempt_questions',0);
    }
    public function test_expired_practice_requires_completion_first(): void
    {
        [$s,$a]=$this->runPractice(); $this->travelTo(Carbon::parse('2026-12-02 01:05:00','UTC'));
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertStatus(409);
        $this->postJson($this->url('practice.finish',$s),['attempt_id'=>$a->id,'revision'=>$a->practice_revision,'confirm'=>1])->assertRedirect();
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertRedirect();
        $this->assertSame('timeout',$a->fresh()->practice_finish_reason);
        $this->assertSame('2026-12-02 02:35:00',$a->fresh()->main_deadline_at->format('Y-m-d H:i:s'));
    }
    public function test_main_timer_is_server_utc_and_separate_from_practice(): void
    {
        [$s,$a]=$this->main(false); $this->travelTo(Carbon::parse('2026-12-02 01:02:00','UTC'));
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertRedirect(); $f=$a->fresh();
        $this->assertSame('in_progress',$f->status); $this->assertSame('2026-12-02 01:02:00',$f->main_started_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-02 02:32:00',$f->main_deadline_at->format('Y-m-d H:i:s'));
        $this->assertTrue($a->practice_deadline_at->equalTo($f->practice_deadline_at)); $this->assertSame(5400,$this->viewMain($s)['remaining_seconds']);
        $this->assertSame(1,$f->main_revision); $this->assertNull($f->submitted_at);
    }
    public function test_start_retry_refresh_and_old_routes_do_not_reset_main(): void
    {
        [$s,$a]=$this->main(); $before=$this->snapshot($a)->map(fn($q)=>[$q->id,$q->option_order])->all();
        $this->travelTo(Carbon::parse('2026-12-02 01:01:00','UTC'));
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertRedirect();
        $this->get($this->url('attempt',$s))->assertRedirect($this->url('main',$s));
        $this->get($this->url('practice',$s))->assertRedirect($this->url('main',$s));
        $this->postJson($this->url('practice.start',$s),$this->startData($a))->assertStatus(409);
        $this->assertSame(5340,$this->viewMain($s)['remaining_seconds']);
        $this->assertSame($before,$this->snapshot($a)->map(fn($q)=>[$q->id,$q->option_order])->all());
        $this->assertTrue($a->main_deadline_at->equalTo($a->fresh()->main_deadline_at));
    }
    public function test_start_rejects_client_timer_and_wrong_attempt(): void
    {
        [$s,$a]=$this->main(false);
        $this->postJson($this->url('main.start',$s),['attempt_id'=>$a->id])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->postJson($this->url('main.start',$s),$this->startData($a)+['deadline_at'=>'2027-01-01'])->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->postJson($this->url('main.start',$s),['attempt_id'=>$a->id+1,'confirm'=>1])->assertStatus(409);
        $this->assertDatabaseCount('exam_attempt_questions',0);
    }
    public function test_insufficient_time_rolls_back_snapshot_and_timer(): void
    {
        [$s,$a]=$this->main(false); $this->travelTo(Carbon::parse('2026-12-02 01:31:00','UTC'));
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertUnprocessable()->assertJsonValidationErrors('session');
        $this->assertDatabaseCount('exam_attempt_questions',0); $this->assertNull($a->fresh()->main_started_at);
    }
    public function test_snapshot_failure_rolls_back_attempt(): void
    {
        $this->mainTypes(['single_choice','multiple_choice']); [$s,$a]=$this->main(false);
        ExamAttemptQuestion::creating(fn($q)=>$q->position===2?throw new \RuntimeException('Injected snapshot failure'):null);
        try { $this->mainEngine()->start($this->student,$s->id,$this->browser,self::DESKTOP,$this->startData($a)); $this->fail('Expected failure'); }
        catch (\RuntimeException $e) { $this->assertSame('Injected snapshot failure',$e->getMessage()); }
        $this->assertDatabaseCount('exam_attempt_questions',0); $this->assertSame('practice_completed',$a->fresh()->status);
    }
    public function test_disabled_shuffle_preserves_assignment_and_option_order(): void
    {
        $this->configure(); $ids=$this->mainTypes(['multiple_choice','matching','short_answer']); [$s,$a]=$this->main();
        $rows=$this->snapshot($a); $this->assertSame($ids,$rows->pluck('question_version_id')->map(fn($v)=>(int)$v)->all());
        $this->assertSame(['item_01','item_02','item_03'],$rows[0]->option_order['items']);
        $this->assertSame(['target_01','target_02'],$rows[1]->option_order['targets']);
        $this->assertSame([],$rows[2]->option_order['items']); $this->assertSame([],$rows[2]->option_order['targets']);
    }
    public function test_enabled_shuffle_is_permutation_and_persists_per_attempt(): void
    {
        $this->configure(true,true); $ids=$this->mainTypes(['multiple_choice','categorical','matching','essay']);
        $other=$this->studentIn($this->classId); [$s,$a]=$this->main();
        $rows=$this->snapshot($a); $this->assertEqualsCanonicalizing($ids,$rows->pluck('question_version_id')->map(fn($v)=>(int)$v)->all());
        $this->assertSame([1,2,3,4],$rows->pluck('position')->all());
        foreach ($rows as $q) {
            $p=$this->viewMain($s,$q->position)['question'];
            $this->assertSame($q->option_order['items'],array_column($p['items'],'key'));
            $this->assertSame($q->option_order['targets'],array_column($p['targets'],'key'));
            $this->assertEqualsCanonicalizing($q->questionVersion->options->whereIn('group_key',['choice','item'])->pluck('option_key')->all(),$q->option_order['items']);
        }
        $this->assertSame($rows->map(fn($q)=>$q->option_order)->all(),$this->snapshot($a)->map(fn($q)=>$q->option_order)->all());
        $otherBrowser=Str::random(40); $token=$this->issue($s)['token'];
        $this->admission()->admit($other,$s->id,$otherBrowser,$token,self::DESKTOP);
        $prepared=$this->attempts()->prepare($other,$s->id,$otherBrowser,self::DESKTOP);
        $practice=app(PracticeEngineService::class);
        $practice->start($other,$s->id,$otherBrowser,self::DESKTOP,['attempt_id'=>$prepared['id'],'confirm'=>1]);
        $practice->finish($other,$s->id,$otherBrowser,self::DESKTOP,['attempt_id'=>$prepared['id'],'revision'=>1,'confirm'=>1]);
        $this->mainEngine()->start($other,$s->id,$otherBrowser,self::DESKTOP,['attempt_id'=>$prepared['id'],'confirm'=>1]);
        $otherAttempt=ExamAttempt::query()->findOrFail($prepared['id']); $otherRows=$this->snapshot($otherAttempt);
        $this->assertEqualsCanonicalizing($ids,$otherRows->pluck('question_version_id')->map(fn($v)=>(int)$v)->all());
        $this->assertSame([],array_values(array_intersect($rows->pluck('id')->all(),$otherRows->pluck('id')->all())));
        $this->assertDatabaseCount('exam_attempt_questions',8);
    }
    public function test_corrupt_option_snapshot_fails_closed(): void
    {
        [$s,$a]=$this->main(); $q=$this->snapshot($a)->sole();
        $q->option_order=['items'=>['item_01','item_01'],'targets'=>[]]; $q->save();
        $this->getJson($this->url('main',$s))->assertStatus(409);
        $this->postJson($this->answerUrl($s,1),$this->answerData($a,'item_01'))->assertStatus(409);
    }
    public function test_corrupt_or_missing_assignment_snapshot_fails_closed(): void
    {
        [$s,$a]=$this->main(); $this->snapshot($a)->sole()->delete();
        $this->getJson($this->url('main',$s))->assertStatus(409);
        $this->postJson($this->url('main.start',$s),$this->startData($a))->assertStatus(409);
    }
    public function test_projection_has_one_question_and_no_answer_keys_or_practice(): void
    {
        $this->mainTypes(['single_choice','essay']); [$s,$a,$g]=$this->main();
        $r=$this->viewMain($s); $practice=(int)$a->examVersion->practiceAssignments()->firstOrFail()->question_version_id;
        $this->assertNotSame($practice,$r['question']['id']); $this->assertSame(2,$r['total']);
        $this->assertArrayNotHasKey('scoring_config',$r['question']); $this->assertArrayNotHasKey('response_config',$r['question']);
        $this->get($this->url('main',$s))->assertOk()->assertSee('Pertanyaan contoh.')->assertDontSee('scoring_config')->assertDontSee('correct_option_keys')->assertDontSee($g->browser_hash);
    }
    public function test_single_choice_saves_and_restores_by_stable_key(): void
    {
        [$s,$a]=$this->main(); $this->saveMain($s,$a,1,'item_01'); $q=$this->snapshot($a)->sole();
        $this->assertSame(['item_01'],$q->answer); $this->assertArrayNotHasKey('answer',$q->toArray());
        $this->assertSame(['item_01'],$this->viewMain($s)['question']['answer']); $this->assertSame(1,$this->viewMain($s)['answered']);
        $this->saveMain($s,$a->fresh(),1,null); $this->assertNull($this->snapshot($a)->sole()->answer);
        $this->assertDatabaseCount('exam_practice_answers',0);
    }
    public function test_multiple_choice_normalizes_and_rejects_duplicates(): void
    {
        $this->mainTypes(['multiple_choice']); [$s,$a]=$this->main();
        $this->postJson($this->answerUrl($s,1),$this->answerData($a,['item_01','item_01']))->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->saveMain($s,$a,1,['item_02','item_01']); $this->assertSame(['item_01','item_02'],$this->snapshot($a)->sole()->answer);
    }
    public function test_categorical_accepts_reuse_and_partial_mapping(): void
    {
        $this->mainTypes(['categorical']); [$s,$a]=$this->main(); $this->get($this->url('main',$s))->assertOk();
        $this->saveMain($s,$a,1,['item_01'=>'target_01','item_02'=>'target_01']);
        $this->assertSame(['item_01'=>'target_01','item_02'=>'target_01'],$this->snapshot($a)->sole()->answer);
        $this->saveMain($s,$a->fresh(),1,['item_01'=>'','item_02'=>'target_02']);
        $this->assertSame(['item_02'=>'target_02'],$this->snapshot($a)->sole()->answer);
    }
    public function test_matching_rejects_reused_target(): void
    {
        $this->mainTypes(['matching']); [$s,$a]=$this->main(); $this->get($this->url('main',$s))->assertOk();
        $this->postJson($this->answerUrl($s,1),$this->answerData($a,['item_01'=>'target_01','item_02'=>'target_01']))->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->saveMain($s,$a,1,['item_01'=>'target_01','item_02'=>'target_02']); $this->assertSame('target_02',$this->snapshot($a)->sole()->answer['item_02']);
    }
    public function test_short_answer_length_and_essay_escaping(): void
    {
        $this->configure(false,false); $this->mainTypes(['short_answer','essay']); [$s,$a]=$this->main();
        $this->postJson($this->answerUrl($s,1),$this->answerData($a,str_repeat('a',1001)))->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->saveMain($s,$a,1,'empat','next'); $this->saveMain($s,$a->fresh(),2,'<script>alert(7)</script>');
        $this->assertSame('empat',$this->snapshot($a)[0]->answer); $this->assertSame('<script>alert(7)</script>',$this->snapshot($a)[1]->answer);
        $this->get($this->mainUrl($s,2))->assertOk()->assertDontSee('<script>alert(7)</script>',false)->assertDontSee('Pedoman');
    }
    public function test_free_navigation_can_go_back_and_save_next(): void
    {
        $this->mainTypes(['single_choice','single_choice','single_choice']); [$s,$a]=$this->main();
        $this->get($this->mainUrl($s,3))->assertOk(); $this->get($this->mainUrl($s,1))->assertOk();
        $this->saveMain($s,$a,2,'item_01','next'); $this->assertSame(3,$this->viewMain($s)['position']);
        $this->assertSame(1,$this->viewMain($s,1)['position']); $this->getJson($this->mainUrl($s,4))->assertNotFound();
    }
    public function test_sequential_navigation_blocks_skip_back_and_old_save(): void
    {
        $this->configure(false,false,'sequential'); $this->mainTypes(['single_choice','single_choice','single_choice']); [$s,$a]=$this->main();
        $this->getJson($this->mainUrl($s,2))->assertStatus(409);
        $this->postJson($this->answerUrl($s,3),$this->answerData($a,'item_01'))->assertStatus(409);
        $this->saveMain($s,$a,1,'item_01','next'); $f=$a->fresh(); $this->assertSame(2,$f->current_position);
        $this->getJson($this->mainUrl($s,1))->assertStatus(409);
        $this->postJson($this->answerUrl($s,1),$this->answerData($f,'item_02'))->assertStatus(409);
        $this->saveMain($s,$f,2,null,'next'); $this->assertSame(3,$a->fresh()->current_position);
    }
    public function test_stale_and_protected_inputs_cannot_change_answer(): void
    {
        [$s,$a]=$this->main(); $this->saveMain($s,$a,1,'item_01');
        $this->postJson($this->answerUrl($s,1),$this->answerData($a,'item_02'))->assertStatus(409);
        $this->postJson($this->answerUrl($s,1),$this->answerData($a->fresh(),'item_02')+['score'=>100])->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->assertSame(['item_01'],$this->snapshot($a)->sole()->answer);
    }
    public function test_exact_deadline_locks_answers_and_hides_questions(): void
    {
        [$s,$a]=$this->main(); $this->saveMain($s,$a,1,'item_01'); $this->travelTo(Carbon::parse('2026-12-02 02:30:00','UTC'));
        $this->postJson($this->answerUrl($s,1),$this->answerData($a->fresh(),'item_02'))->assertStatus(409);
        $r=$this->viewMain($s); $this->assertTrue($r['expired']); $this->assertNull($r['question']); $this->assertSame(0,$r['remaining_seconds']);
        $this->get($this->url('main',$s))->assertOk()->assertDontSee('Pertanyaan contoh.');
        $this->assertSame(['item_01'],$this->snapshot($a)->sole()->answer); $this->assertNull($a->fresh()->submitted_at);
    }
    public function test_other_browser_student_and_staff_cannot_access_main(): void
    {
        [$s,$a]=$this->main(); $this->switchBrowser(Str::random(40));
        $this->getJson($this->url('main',$s))->assertForbidden();
        $this->postJson($this->answerUrl($s,1),$this->answerData($a,'item_01'))->assertForbidden();
        $this->actingAs($this->studentIn($this->classId))->getJson($this->url('main',$s))->assertNotFound();
        $this->actingAs($this->admin)->getJson($this->url('main',$s))->assertForbidden();
    }
    public function test_recovery_preserves_main_clock_snapshot_and_saved_answer(): void
    {
        [$s,$a]=$this->main(); $this->saveMain($s,$a,1,'item_01'); $before=$this->snapshot($a)->sole();
        $new=Str::random(40); $this->travelTo(Carbon::parse('2026-12-02 01:02:00','UTC'));
        $ticket=$this->ticket($s,$new); $this->recovery()->decide($this->teacher,$ticket->id,$this->decision(),true);
        $this->getJson($this->url('main',$s))->assertForbidden(); $this->switchBrowser($new);
        $this->get($this->url('main',$s))->assertOk(); $after=$this->snapshot($a)->sole();
        $this->assertSame($before->id,$after->id); $this->assertSame($before->option_order,$after->option_order); $this->assertSame($before->answer,$after->answer);
        $this->assertTrue($a->main_deadline_at->equalTo($a->fresh()->main_deadline_at));
    }
    public function test_main_media_is_scoped_and_denied_at_deadline(): void
    {
        $v=$this->exam($this->package)->questionAssignments()->firstOrFail()->questionVersion;
        $file=new QuestionMedia(); $file->forceFill(['school_id'=>$this->school->id,'subject_id'=>$this->subjectId,
            'origin_question_id'=>$v->question_id,'created_by'=>$this->admin->id,'path'=>'test/main.png','mime'=>'image/png','bytes'=>68,'width'=>1,'height'=>1]); $file->save();
        Storage::disk('question_media')->put($file->path,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+XvFEAAAAASUVORK5CYII='));
        $source='::image '.$file->id.' Diagram'; $plain=app(RichDocumentService::class)->parse($source)['plain'];
        $v->prompt=$plain; $v->rich_content=['prompt'=>['source'=>$source,'plain'=>$plain]]; $v->save();
        $unused=$file->replicate(); $unused->path='test/unused.png'; $unused->save(); Storage::disk('question_media')->put($unused->path,'fixture');
        [$s,$a]=$this->main(false); $url=route('student.exam-sessions.main.media',[$s->id,$v->id,$file->id]);
        $this->getJson($url)->assertStatus(409); $this->postJson($this->url('main.start',$s),$this->startData($a))->assertRedirect();
        $this->get($this->url('main',$s))->assertOk()->assertSee($url); $this->get($url)->assertOk()->assertHeader('Content-Type','image/png');
        $this->getJson(route('student.exam-sessions.main.media',[$s->id,$v->id,$unused->id]))->assertNotFound();
        $this->travelTo(Carbon::parse('2026-12-02 02:30:00','UTC')); $this->getJson($url)->assertStatus(409);
    }
    public function test_answer_and_revision_are_atomic_and_main_not_submitted(): void
    {
        [$s,$a]=$this->main(); ExamAttempt::updating(fn()=>throw new \RuntimeException('Injected revision failure'));
        try { $this->mainEngine()->save($this->student,$s->id,1,$this->browser,self::DESKTOP,$this->answerData($a,'item_01')); $this->fail('Expected rollback'); }
        catch (\RuntimeException $e) { $this->assertSame('Injected revision failure',$e->getMessage()); }
        $this->assertNull($this->snapshot($a)->sole()->answer); $this->assertSame(1,$a->fresh()->main_revision);
        $this->assertSame('in_progress',$a->fresh()->status); $this->assertNull($a->fresh()->submitted_at);
    }
}
