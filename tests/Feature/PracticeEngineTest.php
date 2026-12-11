<?php
namespace Tests\Feature;

use App\Models\{ExamPackage, ExamPeriod, ExamSession, ExamSessionAdmission, ExamAttempt, ExamAdmissionRecovery, ExamPracticeAnswer, QuestionMedia, ExamVersion, Question, QuestionVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService, ExamQuestionService, ExamPracticeService, ExamSessionService, ExamLifecycleService, ExamAdmissionService, ExamAttemptService, ExamRecoveryService, PracticeEngineService};
use App\Services\Questions\{QuestionBankService, ObjectiveQuestionService, WrittenQuestionService, QuestionPublicationService, DraftRevision, RichDocumentService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PracticeEngineTest extends TestCase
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
    private function qid(ExamAttempt $a): int
    { return (int)$a->examVersion->practiceAssignments()->firstOrFail()->question_version_id; }
    private function answerUrl(ExamSession $s,int $q): string
    { return route('student.exam-sessions.practice.answer',[$s->id,$q]); }
    private function finishData(ExamAttempt $a): array
    { return ['attempt_id'=>$a->id,'revision'=>$a->practice_revision,'confirm'=>1]; }
    private function answerData(ExamAttempt $a,mixed $value): array
    { return ['attempt_id'=>$a->id,'revision'=>$a->practice_revision,'answer'=>$value]; }
    private function engine(): PracticeEngineService { return app(PracticeEngineService::class); }
    private function replacePractice(array $ids): void
    {
        $this->package=app(ExamPracticeService::class)->save($this->admin,$this->package->id,$this->ref($this->package)+[
            'duration_minutes'=>5,'instructions'=>'Baca petunjuk.',
            'selection'=>json_encode(array_map(fn($id)=>['version_id'=>(string)$id,'weight_points'=>1],$ids),JSON_THROW_ON_ERROR)]);
    }
    private function typePractice(string $type): array
    {
        $v=$this->version($this->question($type,'Latihan '.$type));
        $this->replacePractice([$v->id]);
        return $this->runPractice();
    }
    private function saveAnswer(ExamSession $s,ExamAttempt $a,mixed $value): void
    { $this->postJson($this->answerUrl($s,$this->qid($a)),$this->answerData($a,$value))->assertRedirect($this->url('practice',$s)); }
    private function stored(): ExamPracticeAnswer { return ExamPracticeAnswer::query()->sole(); }

    public function test_prepared_page_does_not_start_or_show_questions(): void
    {
        [$s,$a]=$this->runPractice(false);
        $this->get($this->url('attempt',$s))->assertOk()->assertSee($this->url('practice.start',$s))->assertDontSee('Pertanyaan contoh.');
        $this->get($this->url('practice',$s))->assertOk()->assertDontSee('Pertanyaan contoh.');
        $this->assertSame('prepared',$a->fresh()->status);
        $this->assertNull($a->fresh()->practice_started_at);
    }
    public function test_start_uses_server_utc_and_separate_duration(): void
    {
        [$s,$a]=$this->runPractice();
        $this->assertSame('practice',$a->status);
        $this->assertSame('2026-12-02 01:00:00',$a->practice_started_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-02 01:05:00',$a->practice_deadline_at->format('Y-m-d H:i:s'));
        $this->assertSame(1,$a->practice_revision); $this->assertNull($a->submitted_at);
        $r=$this->engine()->show($this->student,$s->id,$this->browser,self::DESKTOP);
        $this->assertSame(300,$r['remaining_seconds']); $this->assertSame(90,$r['main_minutes']);
    }
    public function test_refresh_and_retry_do_not_reset_timer(): void
    {
        [$s,$a]=$this->runPractice(); $this->travelTo(Carbon::parse('2026-12-02 01:02:00','UTC'));
        $this->postJson($this->url('practice.start',$s),['attempt_id'=>$a->id,'confirm'=>1])->assertRedirect($this->url('practice',$s));
        $this->get($this->url('attempt',$s))->assertRedirect($this->url('practice',$s));
        $r=$this->engine()->show($this->student,$s->id,$this->browser,self::DESKTOP);
        $this->assertSame(180,$r['remaining_seconds']); $this->assertTrue($a->practice_deadline_at->equalTo($a->fresh()->practice_deadline_at));
        $this->assertSame(1,$a->fresh()->practice_revision); $this->assertDatabaseCount('exam_attempts',1);
    }
    public function test_start_requires_grant_and_preparation(): void
    {
        [$s,$token]=$this->ready();
        $this->postJson($this->url('practice.start',$s),['attempt_id'=>1,'confirm'=>1])->assertForbidden();
        $this->admit($s,$token);
        $this->postJson($this->url('practice.start',$s),['attempt_id'=>1,'confirm'=>1])->assertNotFound();
        $this->assertDatabaseCount('exam_attempts',0);
    }
    public function test_start_rejects_client_timer_and_wrong_attempt(): void
    {
        [$s,$a]=$this->runPractice(false);
        $this->postJson($this->url('practice.start',$s),['attempt_id'=>$a->id])->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->postJson($this->url('practice.start',$s),['attempt_id'=>$a->id,'confirm'=>1,'deadline_at'=>'2027-01-01'])->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->postJson($this->url('practice.start',$s),['attempt_id'=>$a->id+1,'confirm'=>1])->assertStatus(409);
        $this->assertSame('prepared',$a->fresh()->status);
    }
    public function test_start_rechecks_time_budget(): void
    {
        [$s,$a]=$this->runPractice(false); $this->travelTo(Carbon::parse('2026-12-02 01:26:00','UTC'));
        $this->postJson($this->url('practice.start',$s),['attempt_id'=>$a->id,'confirm'=>1])->assertUnprocessable()->assertJsonValidationErrors('session');
        $this->assertNull($a->fresh()->practice_started_at);
    }
    public function test_active_projection_has_no_key_or_main_question(): void
    {
        [$s,$a,$g]=$this->runPractice();
        $main=(int)$a->examVersion->questionAssignments()->firstOrFail()->question_version_id;
        $r=$this->engine()->show($this->student,$s->id,$this->browser,self::DESKTOP);
        $this->assertSame([$this->qid($a)],array_column($r['questions'],'id'));
        $this->assertNotContains($main,array_column($r['questions'],'id'));
        $this->get($this->url('practice',$s))->assertOk()->assertSee('Pertanyaan contoh.')->assertDontSee('scoring_config')->assertDontSee('correct_option_keys')->assertDontSee($g->browser_hash);
    }

    public function test_active_practice_uses_an_internal_finish_dialog(): void
    {
        [$session] = $this->runPractice();

        $this->get($this->url('practice', $session))
            ->assertOk()
            ->assertSee('<dialog', false)
            ->assertSee('Selesaikan Latihan?')
            ->assertSee('Batal')
            ->assertDontSee('return confirm(', false);
    }

    public function test_single_choice_saved_and_restored_without_score(): void
    {
        [$s,$a]=$this->runPractice(); $this->saveAnswer($s,$a,'item_01');
        $this->assertSame(['item_01'],$this->stored()->answer); $this->assertSame(2,$a->fresh()->practice_revision);
        $this->assertArrayNotHasKey('answer',$this->stored()->toArray());
        $r=$this->engine()->show($this->student,$s->id,$this->browser,self::DESKTOP);
        $this->assertSame(['item_01'],$r['questions'][0]['answer']);
        $this->assertNull($a->fresh()->submitted_at);
        $this->saveAnswer($s,$a->fresh(),null); $this->assertNull($this->stored()->answer);
        $this->assertDatabaseCount('exam_practice_answers',1);
    }
    public function test_invalid_option_main_version_and_protected_payload_rejected(): void
    {
        [$s,$a]=$this->runPractice();
        $this->postJson($this->answerUrl($s,$this->qid($a)),$this->answerData($a,'fake'))->assertUnprocessable()->assertJsonValidationErrors('answer');
        $main=(int)$a->examVersion->questionAssignments()->firstOrFail()->question_version_id;
        $this->postJson($this->answerUrl($s,$main),$this->answerData($a,'item_01'))->assertNotFound();
        $this->postJson($this->answerUrl($s,$this->qid($a)),$this->answerData($a,'item_01')+['score'=>100])->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->assertDatabaseCount('exam_practice_answers',0);
    }
    public function test_stale_answer_cannot_overwrite_new_answer(): void
    {
        [$s,$a]=$this->runPractice(); $this->saveAnswer($s,$a,'item_01');
        $this->postJson($this->answerUrl($s,$this->qid($a)),$this->answerData($a,'item_02'))->assertStatus(409);
        $this->assertSame(['item_01'],$this->stored()->answer);
    }
    public function test_exact_deadline_blocks_new_answers_and_hides_content(): void
    {
        [$s,$a]=$this->runPractice(); $this->saveAnswer($s,$a,'item_01');
        $this->travelTo(Carbon::parse('2026-12-02 01:05:00','UTC'));
        $this->postJson($this->answerUrl($s,$this->qid($a)),$this->answerData($a->fresh(),'item_02'))->assertStatus(409);
        $this->get($this->url('practice',$s))->assertOk()->assertDontSee('Pertanyaan contoh.');
        $this->assertSame(['item_01'],$this->stored()->answer); $this->assertSame('practice',$a->fresh()->status);
    }
    public function test_manual_finish_is_idempotent_and_not_main_submit(): void
    {
        [$s,$a]=$this->runPractice(); $this->travelTo(Carbon::parse('2026-12-02 01:01:00','UTC'));
        $this->postJson($this->url('practice.finish',$s),$this->finishData($a))->assertRedirect($this->url('practice',$s));
        $f=$a->fresh(); $this->assertSame('practice_completed',$f->status); $this->assertSame('manual',$f->practice_finish_reason);
        $this->assertSame('2026-12-02 01:01:00',$f->practice_finished_at->format('Y-m-d H:i:s')); $this->assertNull($f->submitted_at);
        $this->postJson($this->url('practice.finish',$s),$this->finishData($a))->assertRedirect($this->url('practice',$s));
        $this->assertSame($f->practice_revision,$a->fresh()->practice_revision);
    }
    public function test_timeout_completion_records_deadline_not_late_request_time(): void
    {
        [$s,$a]=$this->runPractice(); $this->saveAnswer($s,$a,'item_02');
        $this->travelTo(Carbon::parse('2026-12-02 01:07:00','UTC'));
        $this->postJson($this->url('practice.finish',$s),$this->finishData($a))->assertRedirect($this->url('practice',$s));
        $f=$a->fresh(); $this->assertSame('timeout',$f->practice_finish_reason); $this->assertTrue($f->practice_finished_at->equalTo($a->practice_deadline_at));
        $this->assertSame(['item_02'],$this->stored()->answer);
    }
    public function test_finish_before_start_and_stale_manual_finish_rejected(): void
    {
        [$s,$a]=$this->runPractice(false);
        $this->postJson($this->url('practice.finish',$s),$this->finishData($a))->assertStatus(409);
        $this->postJson($this->url('practice.start',$s),['attempt_id'=>$a->id,'confirm'=>1])->assertRedirect($this->url('practice',$s));
        $a=$a->fresh(); $this->saveAnswer($s,$a,'item_01');
        $this->postJson($this->url('practice.finish',$s),$this->finishData($a))->assertStatus(409);
        $this->assertSame('practice',$a->fresh()->status);
    }
    public function test_completed_practice_cannot_restart_or_change_answers(): void
    {
        [$s,$a]=$this->runPractice(); $this->postJson($this->url('practice.finish',$s),$this->finishData($a))->assertRedirect();
        $f=$a->fresh(); $this->postJson($this->url('practice.start',$s),['attempt_id'=>$a->id,'confirm'=>1])->assertRedirect();
        $this->postJson($this->answerUrl($s,$this->qid($a)),$this->answerData($f,'item_01'))->assertStatus(409);
        $this->get($this->url('practice',$s))->assertOk()->assertSee('Latihan selesai')->assertDontSee('Pertanyaan contoh.');
        $this->assertSame($f->practice_revision,$a->fresh()->practice_revision);
    }
    public function test_multiple_choice_normalizes_and_rejects_duplicates(): void
    {
        [$s,$a]=$this->typePractice('multiple_choice');
        $this->postJson($this->answerUrl($s,$this->qid($a)),$this->answerData($a,['item_01','item_01']))->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->saveAnswer($s,$a,['item_02','item_01']); $this->assertSame(['item_01','item_02'],$this->stored()->answer);
    }
    public function test_categorical_allows_same_target_and_blank_item(): void
    {
        [$s,$a]=$this->typePractice('categorical'); $this->get($this->url('practice',$s))->assertOk();
        $this->saveAnswer($s,$a,['item_01'=>'target_01','item_02'=>'target_01']);
        $this->assertSame(['item_01'=>'target_01','item_02'=>'target_01'],$this->stored()->answer);
        $this->saveAnswer($s,$a->fresh(),['item_01'=>'','item_02'=>'target_02']);
        $this->assertSame(['item_02'=>'target_02'],$this->stored()->answer);
    }
    public function test_matching_rejects_duplicate_target(): void
    {
        [$s,$a]=$this->typePractice('matching');
        $this->postJson($this->answerUrl($s,$this->qid($a)),$this->answerData($a,['item_01'=>'target_01','item_02'=>'target_01']))->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->saveAnswer($s,$a,['item_01'=>'target_01','item_02'=>'target_02']);
        $this->assertSame('target_02',$this->stored()->answer['item_02']);
    }
    public function test_short_answer_is_text_and_length_bounded(): void
    {
        [$s,$a]=$this->typePractice('short_answer');
        $this->postJson($this->answerUrl($s,$this->qid($a)),$this->answerData($a,str_repeat('a',1001)))->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->saveAnswer($s,$a,'empat'); $this->assertSame('empat',$this->stored()->answer);
    }
    public function test_essay_is_escaped_and_not_manually_graded(): void
    {
        [$s,$a]=$this->typePractice('essay'); $this->saveAnswer($s,$a,'<script>alert(7)</script>');
        $this->assertSame('<script>alert(7)</script>',$this->stored()->answer);
        $this->get($this->url('practice',$s))->assertOk()->assertDontSee('<script>alert(7)</script>',false)->assertDontSee('Pedoman');
    }
    public function test_other_browser_cannot_read_write_or_finish(): void
    {
        [$s,$a]=$this->runPractice(); $this->switchBrowser(Str::random(40));
        $this->getJson($this->url('practice',$s))->assertForbidden();
        $this->postJson($this->answerUrl($s,$this->qid($a)),$this->answerData($a,'item_01'))->assertForbidden();
        $this->postJson($this->url('practice.finish',$s),$this->finishData($a))->assertForbidden();
        $this->assertDatabaseCount('exam_practice_answers',0);
    }
    public function test_active_recovery_preserves_deadline_and_answers_even_when_expired(): void
    {
        [$s,$a,$g]=$this->runPractice(); $this->saveAnswer($s,$a,'item_01');
        $new=Str::random(40); $this->travelTo(Carbon::parse('2026-12-02 01:02:00','UTC')); $ticket=$this->ticket($s,$new);
        $this->travelTo(Carbon::parse('2026-12-02 01:06:00','UTC'));
        $this->recovery()->decide($this->teacher,$ticket->id,$this->decision(),true);
        $this->getJson($this->url('practice',$s))->assertForbidden();
        $this->switchBrowser($new); $this->get($this->url('practice',$s))->assertOk()->assertDontSee('Pertanyaan contoh.');
        $this->assertTrue($a->practice_deadline_at->equalTo($a->fresh()->practice_deadline_at));
        $this->assertSame(['item_01'],$this->stored()->answer);
        $this->postJson($this->url('practice.finish',$s),$this->finishData($a->fresh()))->assertRedirect();
        $this->assertSame('timeout',$a->fresh()->practice_finish_reason);
    }
    public function test_media_is_scoped_to_active_practice_and_referenced_files(): void
    {
        // Construct valid historical published fixture with image using the same rich parser as 3.4.
        $v=$this->exam($this->package)->practiceAssignments()->firstOrFail()->questionVersion;
        $file=new QuestionMedia(); $file->forceFill(['school_id'=>$this->school->id,'subject_id'=>$this->subjectId,
            'origin_question_id'=>$v->question_id,'created_by'=>$this->admin->id,'path'=>'test/practice.png','mime'=>'image/png','bytes'=>68,'width'=>1,'height'=>1]); $file->save();
        Storage::disk('question_media')->put($file->path,base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+XvFEAAAAASUVORK5CYII='));
        $source='::image '.$file->id.' Diagram'; $plain=app(RichDocumentService::class)->parse($source)['plain'];
        $v->prompt=$plain; $v->rich_content=['prompt'=>['source'=>$source,'plain'=>$plain]]; $v->save();
        $unused=$file->replicate(); $unused->path='test/unused.png'; $unused->save(); Storage::disk('question_media')->put($unused->path,'fixture');
        [$s,$a]=$this->runPractice(false); $url=route('student.exam-sessions.practice.media',[$s->id,$v->id,$file->id]);
        $this->getJson($url)->assertStatus(409);
        $this->postJson($this->url('practice.start',$s),['attempt_id'=>$a->id,'confirm'=>1])->assertRedirect();
        $this->get($url)->assertOk()->assertHeader('Content-Type','image/png');
        $this->getJson(route('student.exam-sessions.practice.media',[$s->id,$v->id,$unused->id]))->assertNotFound();
        $this->travelTo(Carbon::parse('2026-12-02 01:05:00','UTC')); $this->getJson($url)->assertStatus(409);
    }
    public function test_answer_and_revision_rollback_together(): void
    {
        [$s,$a]=$this->runPractice();
        ExamAttempt::updating(fn()=>throw new \RuntimeException('Injected revision failure'));
        try { $this->engine()->save($this->student,$s->id,$this->qid($a),$this->browser,self::DESKTOP,$this->answerData($a,'item_01')); $this->fail('Expected rollback'); }
        catch (\RuntimeException $e) { $this->assertSame('Injected revision failure',$e->getMessage()); }
        $this->assertDatabaseCount('exam_practice_answers',0); $this->assertSame(1,$a->fresh()->practice_revision);
    }
    public function test_practice_completion_does_not_unlock_next_exam_or_other_account(): void
    {
        $p=$this->publishPackage(); $p2=$this->publishPackage($this->package());
        $s=$this->save(['version_refs'=>[$this->versionRef($p),$this->versionRef($p2)],'ends_at'=>'2026-12-02T12:00']);
        $s=$this->sessions->schedule($this->admin,$s->id,$this->scheduleData($s)); $r=$this->issue($s);
        $this->travelTo(Carbon::parse('2026-12-02 01:00:00','UTC')); $this->admit($s,$r['token']); $this->prepared($s); $a=ExamAttempt::query()->sole();
        $this->postJson($this->url('practice.start',$s),['attempt_id'=>$a->id,'confirm'=>1])->assertRedirect();
        $this->postJson($this->url('practice.finish',$s),$this->finishData($a->fresh()))->assertRedirect();
        $this->assertSame($a->id,$this->prepared($s)['id']); $this->assertDatabaseCount('exam_attempts',1);
        $other=$this->studentIn($this->classId); $this->actingAs($other)->getJson($this->url('practice',$s))->assertNotFound();
        $this->actingAs($this->admin)->getJson($this->url('practice',$s))->assertForbidden();
    }
}
