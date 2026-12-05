<?php
namespace Tests\Feature;

use App\Models\{ExamPackage, ExamPeriod, ExamSession, ExamSessionAdmission, ExamAttempt, ExamAdmissionRecovery, ExamPracticeAnswer, ExamAttemptQuestion, ExamMainSyncReceipt, QuestionMedia, ExamVersion, Question, QuestionVersion, School, User};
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

class ExamAutosaveTest extends TestCase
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
    public function test_page_has_autosave_and_manual_fallback_without_private_data(): void
    {
        [$s,$a,$g]=$this->main();
        $this->get($this->url('main',$s))->assertOk()->assertSee('examAutosave')->assertSee($this->syncUrl($s))
            ->assertSee('Tandai ragu-ragu')->assertSee($this->answerUrl($s,1))->assertDontSee('correct_option_keys')
            ->assertDontSee('scoring_config')->assertDontSee($g->browser_hash)->assertDontSee('fingerprint');
        $this->assertFalse($this->snapshot($a)->sole()->flagged);
    }
    public function test_sync_acknowledges_only_committed_answer_and_flag(): void
    {
        [$s,$a]=$this->main(); $data=$this->payload($a,'item_01',true);
        $this->sendSync($s,$data)->assertOk()->assertJsonPath('request_id',$data['request_id'])
            ->assertJsonPath('attempt_id',$a->id)->assertJsonPath('revision',2)->assertJsonPath('current_revision',2)
            ->assertJsonPath('position',1)->assertJsonPath('question_position',1)->assertJsonPath('question_answered',true)
            ->assertJsonPath('question_flagged',true)->assertJsonPath('answered',1)->assertJsonPath('replayed',false);
        $q=$this->snapshot($a)->sole(); $this->assertSame(['item_01'],$q->answer); $this->assertTrue($q->flagged);
        $this->assertSame(2,$a->fresh()->main_revision); $this->assertDatabaseCount('exam_main_sync_receipts',1);
        $receipt=ExamMainSyncReceipt::query()->sole(); $this->assertSame(64,strlen($receipt->fingerprint));
        $this->assertArrayNotHasKey('fingerprint',$receipt->toArray()); $this->assertArrayNotHasKey('ack',$receipt->toArray());
        $this->assertArrayNotHasKey('answer',$receipt->ack); $this->assertNull($a->fresh()->submitted_at);
    }
    public function test_retry_same_request_does_not_write_again(): void
    {
        [$s,$a]=$this->main(); $data=$this->payload($a);
        $this->sendSync($s,$data)->assertOk()->assertJsonPath('revision',2);
        $before=$this->snapshot($a)->sole(); $this->travelTo(Carbon::parse('2026-12-02 01:01:00','UTC'));
        $this->sendSync($s,$data)->assertOk()->assertJsonPath('replayed',true)->assertJsonPath('revision',2);
        $this->assertSame(2,$a->fresh()->main_revision); $this->assertDatabaseCount('exam_main_sync_receipts',1);
        $this->assertTrue($before->saved_at->equalTo($this->snapshot($a)->sole()->saved_at));
    }
    public function test_same_id_with_changed_payload_is_conflict(): void
    {
        [$s,$a]=$this->main(); $data=$this->payload($a); $this->sendSync($s,$data)->assertOk();
        $this->sendSync($s,array_replace($data,['answer'=>'item_02']))->assertStatus(409);
        $this->sendSync($s,array_replace($data,['flagged'=>true]))->assertStatus(409);
        $this->assertSame(['item_01'],$this->snapshot($a)->sole()->answer); $this->assertFalse($this->snapshot($a)->sole()->flagged);
        $this->assertDatabaseCount('exam_main_sync_receipts',1);
    }
    public function test_stale_new_request_cannot_overwrite(): void
    {
        [$s,$a]=$this->main(); $this->sendSync($s,$this->payload($a))->assertOk();
        $this->sendSync($s,$this->payload($a,'item_02',true))->assertStatus(409);
        $this->assertSame(['item_01'],$this->snapshot($a)->sole()->answer); $this->assertSame(2,$a->fresh()->main_revision);
        $this->assertDatabaseCount('exam_main_sync_receipts',1);
    }
    public function test_old_ack_exposes_current_revision_without_reapplying(): void
    {
        [$s,$a]=$this->main(); $first=$this->payload($a); $this->sendSync($s,$first)->assertOk();
        $this->sendSync($s,$this->payload($a->fresh(),'item_02',true))->assertOk();
        $this->sendSync($s,$first)->assertOk()->assertJsonPath('revision',2)->assertJsonPath('current_revision',3)->assertJsonPath('replayed',true);
        $this->assertSame(['item_02'],$this->snapshot($a)->sole()->answer); $this->assertDatabaseCount('exam_main_sync_receipts',2);
    }
    public function test_sequential_next_retry_works_after_position_advanced(): void
    {
        $this->configure(false,false,'sequential'); $this->mainTypes(['single_choice','single_choice']); [$s,$a]=$this->main();
        $data=$this->payload($a,'item_01',true,'next');
        $this->sendSync($s,$data)->assertOk()->assertJsonPath('position',2);
        $this->sendSync($s,$data)->assertOk()->assertJsonPath('position',2)->assertJsonPath('replayed',true);
        $this->assertSame(2,$a->fresh()->current_position); $this->assertSame(2,$a->fresh()->main_revision);
        $this->assertTrue($this->snapshot($a)[0]->flagged); $this->assertDatabaseCount('exam_main_sync_receipts',1);
        $this->sendSync($s,$this->payload($a->fresh()),1)->assertStatus(409);
    }
    public function test_sequential_go_and_skip_are_rejected(): void
    {
        $this->configure(false,false,'sequential'); $this->mainTypes(['single_choice','single_choice','single_choice']); [$s,$a]=$this->main();
        $this->sendSync($s,$this->payload($a,null,false,'go',3))->assertStatus(409);
        $this->sendSync($s,$this->payload($a),2)->assertStatus(409);
        $this->assertSame(1,$a->fresh()->current_position); $this->assertDatabaseCount('exam_main_sync_receipts',0);
    }
    public function test_free_navigation_saves_answer_flag_and_resume_position_together(): void
    {
        $this->mainTypes(['single_choice','single_choice','single_choice']); [$s,$a]=$this->main();
        $this->sendSync($s,$this->payload($a,'item_01',true,'go',3))->assertOk()->assertJsonPath('position',3);
        $r=$this->viewMain($s); $this->assertSame(3,$r['position']); $this->assertTrue($r['navigation'][0]['flagged']);
        $this->assertSame(['item_01'],$this->viewMain($s,1)['question']['answer']);
        $this->assertSame(3,$a->fresh()->current_position); // direct GET is read-only
        $this->sendSync($s,$this->payload($a->fresh(),null,false,'go',2),3)->assertOk()->assertJsonPath('position',2);
        $this->assertSame(2,$this->viewMain($s)['position']);
    }
    public function test_invalid_destination_rolls_back_everything(): void
    {
        [$s,$a]=$this->main(); $this->sendSync($s,$this->payload($a,'item_01',true,'go',2))->assertNotFound();
        $this->assertNull($this->snapshot($a)->sole()->answer); $this->assertFalse($this->snapshot($a)->sole()->flagged);
        $this->assertSame(1,$a->fresh()->main_revision); $this->assertDatabaseCount('exam_main_sync_receipts',0);
    }
    public function test_last_question_next_does_not_submit_or_save(): void
    {
        [$s,$a]=$this->main(); $this->sendSync($s,$this->payload($a,'item_01',true,'next'))->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->assertNull($a->fresh()->submitted_at); $this->assertNull($this->snapshot($a)->sole()->answer);
        $this->assertDatabaseCount('exam_main_sync_receipts',0);
    }
    public function test_flag_blank_answer_and_unflag_without_counting_as_answered(): void
    {
        [$s,$a]=$this->main(); $this->sendSync($s,$this->payload($a,null,true))->assertOk()->assertJsonPath('answered',0)->assertJsonPath('question_flagged',true);
        $this->assertTrue($this->viewMain($s)['question']['flagged']);
        $this->sendSync($s,$this->payload($a->fresh(),null,false))->assertOk()->assertJsonPath('question_flagged',false);
        $this->assertFalse($this->snapshot($a)->sole()->flagged); $this->assertNull($this->snapshot($a)->sole()->answer);
    }
    public function test_invalid_request_id_missing_answer_and_protected_fields_rejected(): void
    {
        [$s,$a]=$this->main(); $data=$this->payload($a);
        $this->sendSync($s,array_replace($data,['request_id'=>'not-a-uuid']))->assertUnprocessable()->assertJsonValidationErrors('request_id');
        $missing=$data; unset($missing['answer']); $this->sendSync($s,$missing)->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->sendSync($s,array_replace($data,['flagged'=>'yes']))->assertUnprocessable()->assertJsonValidationErrors('flagged');
        $this->sendSync($s,$data+['score'=>100])->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->sendSync($s,array_replace($data,['target'=>1]))->assertUnprocessable()->assertJsonValidationErrors('target');
        $this->assertDatabaseCount('exam_main_sync_receipts',0);
    }
    public function test_invalid_option_does_not_consume_request_id_or_revision(): void
    {
        [$s,$a]=$this->main(); $data=$this->payload($a,'fake');
        $this->sendSync($s,$data)->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->assertDatabaseCount('exam_main_sync_receipts',0); $this->assertSame(1,$a->fresh()->main_revision);
        $this->sendSync($s,array_replace($data,['answer'=>'item_01']))->assertOk();
    }
    public function test_multiple_choice_sync_and_clear(): void
    {
        $this->mainTypes(['multiple_choice']); [$s,$a]=$this->main();
        $this->sendSync($s,$this->payload($a,['item_02','item_01']))->assertOk();
        $this->assertSame(['item_01','item_02'],$this->snapshot($a)->sole()->answer);
        $this->sendSync($s,$this->payload($a->fresh(),[]))->assertOk()->assertJsonPath('answered',0);
        $this->assertNull($this->snapshot($a)->sole()->answer);
    }
    public function test_categorical_map_key_order_does_not_change_retry_fingerprint(): void
    {
        $this->mainTypes(['categorical']); [$s,$a]=$this->main();
        $data=$this->payload($a,['item_02'=>'target_01','item_01'=>'target_01']); $this->sendSync($s,$data)->assertOk();
        $data['answer']=['item_01'=>'target_01','item_02'=>'target_01'];
        $this->sendSync($s,$data)->assertOk()->assertJsonPath('replayed',true);
        $this->assertSame(2,$a->fresh()->main_revision);
    }
    public function test_matching_invalid_duplicate_target_not_saved(): void
    {
        $this->mainTypes(['matching']); [$s,$a]=$this->main();
        $this->sendSync($s,$this->payload($a,['item_01'=>'target_01','item_02'=>'target_01']))->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->sendSync($s,$this->payload($a,['item_01'=>'target_01','item_02'=>'target_02']))->assertOk();
        $this->assertSame('target_02',$this->snapshot($a)->sole()->answer['item_02']);
    }
    public function test_written_answers_keep_length_bounds_and_escaping(): void
    {
        $this->mainTypes(['short_answer','essay']); [$s,$a]=$this->main();
        $this->sendSync($s,$this->payload($a,str_repeat('a',1001)))->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->sendSync($s,$this->payload($a,'empat',false,'next'))->assertOk();
        $this->sendSync($s,$this->payload($a->fresh(),str_repeat('a',20001)),2)->assertUnprocessable()->assertJsonValidationErrors('answer');
        $this->sendSync($s,$this->payload($a->fresh(),'<script>alert(7)</script>'),2)->assertOk();
        $this->assertSame('<script>alert(7)</script>',$this->snapshot($a)[1]->answer);
        $this->get($this->url('main',$s))->assertOk()->assertDontSee('<script>alert(7)</script>',false);
    }
    public function test_deadline_rejects_new_and_replayed_sync(): void
    {
        [$s,$a]=$this->main(); $data=$this->payload($a); $this->sendSync($s,$data)->assertOk();
        $this->travelTo(Carbon::parse('2026-12-02 02:30:00','UTC'));
        $this->sendSync($s,$data)->assertStatus(409); $this->sendSync($s,$this->payload($a->fresh(),'item_02'))->assertStatus(409);
        $this->assertSame(['item_01'],$this->snapshot($a)->sole()->answer); $this->assertDatabaseCount('exam_main_sync_receipts',1);
    }
    public function test_sync_before_main_start_is_rejected(): void
    {
        [$s,$a]=$this->main(false); $data=$this->payload($a); $data['revision']=1;
        $this->sendSync($s,$data)->assertStatus(409); $this->assertDatabaseCount('exam_main_sync_receipts',0);
        $this->assertDatabaseCount('exam_attempt_questions',0);
    }
    public function test_wrong_attempt_and_browser_cannot_read_receipt(): void
    {
        [$s,$a]=$this->main(); $data=$this->payload($a); $this->sendSync($s,$data)->assertOk();
        $this->sendSync($s,array_replace($data,['attempt_id'=>$a->id+1]))->assertStatus(409);
        $this->switchBrowser(Str::random(40)); $this->sendSync($s,$data)->assertForbidden();
        $this->assertDatabaseCount('exam_main_sync_receipts',1);
    }
    public function test_other_student_foreign_school_and_staff_cannot_sync(): void
    {
        [$s,$a]=$this->main(); $data=$this->payload($a);
        $this->actingAs($this->studentIn($this->classId)); $this->sendSync($s,$data)->assertNotFound();
        $other=School::factory()->create(); $student=User::factory()->for($other)->student()->create();
        config(['cbt.school_code'=>$other->code]);
        $this->actingAs($student); $this->sendSync($s,$data)->assertNotFound(); // school scope
        config(['cbt.school_code'=>$this->school->code]);
        $this->actingAs($this->admin); $this->sendSync($s,$data)->assertForbidden();
        $this->assertDatabaseCount('exam_main_sync_receipts',0);
    }
    public function test_recovery_preserves_answer_flag_position_clock_and_revokes_old_browser(): void
    {
        $this->mainTypes(['single_choice','single_choice']); [$s,$a]=$this->main();
        $data=$this->payload($a,'item_01',true,'go',2); $this->sendSync($s,$data)->assertOk();
        $new=Str::random(40); $this->travelTo(Carbon::parse('2026-12-02 01:02:00','UTC'));
        $ticket=$this->ticket($s,$new); $this->recovery()->decide($this->teacher,$ticket->id,$this->decision(),true);
        $this->sendSync($s,$data)->assertForbidden(); $this->switchBrowser($new);
        $this->get($this->url('main',$s))->assertOk(); $f=$a->fresh();
        $this->assertSame(2,$f->current_position); $this->assertTrue($this->snapshot($a)[0]->flagged);
        $this->assertSame(['item_01'],$this->snapshot($a)[0]->answer); $this->assertTrue($a->main_deadline_at->equalTo($f->main_deadline_at));
        $this->sendSync($s,$this->payload($f,'item_02'),2)->assertOk(); $this->assertDatabaseCount('exam_main_sync_receipts',2);
    }
    public function test_receipt_failure_rolls_back_answer_flag_position_and_revision(): void
    {
        $this->mainTypes(['single_choice','single_choice']); [$s,$a]=$this->main();
        ExamMainSyncReceipt::creating(fn()=>throw new \RuntimeException('Injected receipt failure'));
        try { $this->mainEngine()->sync($this->student,$s->id,1,$this->browser,self::DESKTOP,$this->payload($a,'item_01',true,'go',2)); $this->fail('Expected rollback'); }
        catch (\RuntimeException $e) { $this->assertSame('Injected receipt failure',$e->getMessage()); }
        $this->assertNull($this->snapshot($a)[0]->answer); $this->assertFalse($this->snapshot($a)[0]->flagged);
        $this->assertSame(1,$a->fresh()->current_position); $this->assertSame(1,$a->fresh()->main_revision);
        $this->assertDatabaseCount('exam_main_sync_receipts',0);
    }
    public function test_manual_fallback_keeps_flag_and_shares_revision_guard(): void
    {
        [$s,$a]=$this->main(); $data=$this->payload($a,'item_01',true); $this->sendSync($s,$data)->assertOk();
        $this->postJson($this->answerUrl($s,1),$this->answerData($a,'item_02'))->assertStatus(409);
        $this->saveMain($s,$a->fresh(),1,'item_02'); $this->assertTrue($this->snapshot($a)->sole()->flagged);
        $this->sendSync($s,$data)->assertOk()->assertJsonPath('current_revision',3);
        $this->assertSame(['item_02'],$this->snapshot($a)->sole()->answer); $this->assertDatabaseCount('exam_main_sync_receipts',1);
    }
}