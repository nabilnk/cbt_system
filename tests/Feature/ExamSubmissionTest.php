<?php
namespace Tests\Feature;

use App\Models\{ExamPackage, ExamPeriod, ExamSession, ExamSessionAdmission, ExamAttempt, ExamAdmissionRecovery, ExamPracticeAnswer, ExamAttemptQuestion, ExamMainSyncReceipt, ExamSecurityEvent, QuestionMedia, ExamVersion, Question, QuestionVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService, ExamQuestionService, ExamPracticeService, ExamSessionService, ExamLifecycleService, ExamAdmissionService, ExamAttemptService, ExamRecoveryService, PracticeEngineService, MainExamEngineService, ExamSecurityService, ExamSubmissionService};
use App\Services\Questions\{QuestionBankService, ObjectiveQuestionService, WrittenQuestionService, QuestionPublicationService, DraftRevision, RichDocumentService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Tests\Support\ExamAnswerEvaluationCases;
use Tests\Support\EssayGradingCases;
use Tests\Support\RegularScoringCases;
use Tests\Support\ScoringCohortCases;
use Tests\Support\ExamItemAnalysisCases;

class ExamSubmissionTest extends TestCase
{
    use RefreshDatabase;
    use ExamAnswerEvaluationCases;
    use EssayGradingCases;
    use RegularScoringCases;
    use \Tests\Support\ResultPublicationCases;
    use \Tests\Support\ResultHistoryCases;
    use ScoringCohortCases;
    use ExamItemAnalysisCases;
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
        $this->travelTo(Carbon::parse('2026-12-01 00:00:00', 'UTC'));
        Storage::fake('question_media');
        $this->school = School::factory()->create(['timezone' => 'Asia/Jakarta']);
        $this->admin = User::factory()->for($this->school)->admin()->create();
        $this->teacher = User::factory()->for($this->school)->teacher()->create();
        config(['cbt.school_code' => $this->school->code]);
        $this->exams = app(ExamFoundationService::class);
        $this->config = app(ExamConfigurationService::class);
        $this->bank = app(QuestionBankService::class);
        $this->sessions = app(ExamSessionService::class);
        [$this->subjectId, $this->semesterId, $this->classId] = $this->academic($this->school);
        $this->period = $this->exams->createPeriod($this->admin, ['semester_id' => $this->semesterId, 'code' => 'PAS-01', 'name' => 'PAS', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-15']);
        $this->student = $this->studentIn($this->classId);
        $this->package = $this->package();
        $this->licenseUntil('2027-06-30');
        $this->browser = Str::random(40);
        $this->withCookie(config("session.cookie"), $this->browser);
        $this->withCredentials();
        $this->withHeader("User-Agent", self::DESKTOP);
        $this->actingAs($this->student);
    }

    private function academic(School $school): array
    {
        $calendar = app(AcademicCalendarService::class);
        $catalog = app(MasterCatalogService::class);
        $year = $calendar->saveYear($school, ['starts_on' => '2026-07-01', 'ends_on' => '2027-06-30']);
        $semester = $calendar->saveSemester($school, $year->id, ['number' => 1, 'starts_on' => '2026-07-01', 'ends_on' => '2026-12-31']);
        $calendar->activateYear($school, $year->id);
        $calendar->activateSemester($school, $year->id, $semester->id);
        $subject = $catalog->saveSubject($school, ['code' => 'MTK', 'name' => 'Matematika', 'is_active' => true]);
        $class = $catalog->saveSchoolClass($school, ['academic_year_id' => $year->id, 'grade' => 10, 'name' => 'A', 'is_active' => true]);
        return [$subject->id, $semester->id, $class->id];
    }

    private function question(
        string $type = 'single_choice',
        string $title = 'Aljabar',
        bool $publish = true,
        ?User $actor = null,
        ?int $subject = null
    ): Question {
        $actor ??= $this->admin;
        $q = $this->bank->createDraft($actor, [
            'subject_id' => $subject ?? $this->subjectId,
            'type' => $type,
            'title' => $title,
            'competency' => 'Kompetensi contoh'
        ]);
        if (!$publish)
            return $q;
        $v = $this->version($q);
        $base = ['version_id' => $v->id, 'prompt' => 'Pertanyaan contoh.'];
        $payload = match ($type) {
            'single_choice' => $base + ['method' => 'all_or_nothing', 'items' => [['content' => 'A', 'correct' => '1'], ['content' => 'B', 'correct' => '0']]],
            'multiple_choice' => $base + ['method' => 'proportional', 'items' => [['content' => 'A', 'correct' => '1'], ['content' => 'B', 'correct' => '1'], ['content' => 'C', 'correct' => '0']]],
            'categorical', 'matching' => $base + ['method' => 'proportional', 'items' => [['content' => 'A', 'target' => '0'], ['content' => 'B', 'target' => '1']], 'targets' => ['X', 'Y']],
            'short_answer' => $base + ['case_sensitive' => '0', 'alternatives' => [['text' => 'empat', 'credit_percent' => 100]]],
            'essay' => $base + ['guidance' => 'Pedoman', 'criteria' => [['description' => 'Konsep', 'max_points' => 20]]],
        };
        $editor = $q->type->usesOptions() ? app(ObjectiveQuestionService::class) : app(WrittenQuestionService::class);
        $editor->save($actor, $q->id, $payload);
        $this->publish($q, $actor);
        return $q->fresh();
    }

    private function version(Question $q): QuestionVersion
    {
        return $q->latestVersion()->firstOrFail();
    }
    private function publish(Question $q, ?User $actor = null): QuestionVersion
    {
        $v = $this->version($q);
        app(QuestionPublicationService::class)->publish($actor ?? $this->admin, $q->id, $v->id, DraftRevision::token($v));
        return $this->version($q);
    }

    private function studentIn(int $classId, bool $active = true): User
    {
        // Fixture enrollment only: bypass license creation, not session validation.
        $student = User::factory()->for($this->school)->student()->create(['is_active' => $active]);
        DB::table('student_enrollments')->insert([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->period->academic_year_id,
            'school_class_id' => $classId,
            'current_slot' => 1,
            'started_at' => now(),
            'ended_at' => null,
            'created_at' => now(),
            'updated_at' => now()
        ]);
        return $student;
    }
    private function classB(): int
    {
        return app(MasterCatalogService::class)->saveSchoolClass($this->school, ['academic_year_id' => $this->period->academic_year_id, 'grade' => 10, 'name' => 'B', 'is_active' => true])->id;
    }
    private function package(?int $class = null, ?ExamPeriod $period = null, bool $ready = true): ExamPackage
    {
        $p = $this->exams->createPackage($this->admin, ['exam_period_id' => ($period ?? $this->period)->id, 'subject_id' => $this->subjectId, 'title' => 'Paket contoh']);
        if (!$ready)
            return $p;
        $p = $this->config->save($this->admin, $p->id, $this->ref($p) + [
            'class_ids' => [$class ?? $this->classId],
            'duration_minutes' => 90,
            'submit_mode' => 'flexible',
            'navigation_mode' => 'free',
            'scoring_mode' => 'regular',
            'weight_mode' => 'equal',
            'shuffle_questions' => '0',
            'shuffle_answers' => '1',
            'show_result' => '0',
            'violation_tolerance' => 2
        ]);
        $main = $this->version($this->question());
        $practice = $this->version($this->question('single_choice', 'Latihan'));
        $p = app(ExamQuestionService::class)->save($this->admin, $p->id, $this->ref($p) + ['selection' => json_encode([['version_id' => (string) $main->id, 'weight_points' => 1]], JSON_THROW_ON_ERROR)]);
        return app(ExamPracticeService::class)->save($this->admin, $p->id, $this->ref($p) + [
            'duration_minutes' => 5,
            'instructions' => 'Baca petunjuk.',
            'selection' => json_encode([['version_id' => (string) $practice->id, 'weight_points' => 1]], JSON_THROW_ON_ERROR)
        ]);
    }
    private function ref(ExamPackage $p): array
    {
        $v = $p->latestVersion()->firstOrFail();
        return ['version_id' => $v->id, 'draft_revision' => $v->draft_revision];
    }
    private function versionRef(ExamPackage $p): string
    {
        $v = $this->ref($p);
        return $v['version_id'] . ':' . $v['draft_revision'];
    }
    private function data(array $extra = []): array
    {
        return array_replace([
            'exam_period_id' => $this->period->id,
            'code' => 'S1',
            'name' => 'Sesi 1',
            'starts_at' => '2026-12-02T08:00',
            'ends_at' => '2026-12-02T10:00',
            'version_refs' => [$this->versionRef($this->package)],
            'class_ids' => [$this->classId],
            'supervisor_ids' => [$this->teacher->id],
            'token_ttl_minutes' => 15,
            'enrollment_mode' => 'all'
        ], $extra);
    }
    private function save(array $extra = []): ExamSession
    {
        return $this->sessions->save($this->admin, null, $this->data($extra));
    }
    private function licenseUntil(string $date): void
    {
        $relation = $this->school->license();
        $license = $relation->first() ?? $relation->getRelated()->newInstance();
        $license->forceFill(['expires_on' => $date, 'student_limit' => 500]);
        $relation->save($license);
    }
    private function lifecycle(): ExamLifecycleService
    {
        return app(ExamLifecycleService::class);
    }
    private function publishPackage(?ExamPackage $p = null): ExamPackage
    {
        $p ??= $this->package;
        return $this->lifecycle()->publish($this->admin, $p->id, $this->ref($p) + ['confirm' => 1]);
    }
    private function scheduleData(ExamSession $s): array
    {
        return ['revision' => $s->revision, 'confirm' => 1];
    }
    private function publishedPlan(array $extra = []): ExamSession
    {
        $this->publishPackage();
        return $this->save($extra);
    }
    private function scheduled(): ExamSession
    {
        $s = $this->publishedPlan();
        return $this->sessions->schedule($this->admin, $s->id, $this->scheduleData($s));
    }
    private function exam(ExamPackage $p): ExamVersion
    {
        return $p->latestVersion()->firstOrFail();
    }

    private function issue(ExamSession $s): array
    {
        return $this->sessions->issueToken($this->admin, $s->id, ['revision' => $s->fresh()->revision]);
    }
    private function ready(bool $open = true): array
    {
        $result = $this->issue($this->scheduled());
        if ($open)
            $this->travelTo(Carbon::parse('2026-12-02 01:00:00', 'UTC'));
        return [$result['session'], $result['token']];
    }
    private function admission(): ExamAdmissionService
    {
        return app(ExamAdmissionService::class);
    }
    private function url(string $name, ?ExamSession $s = null): string
    {
        return route('student.exam-sessions.' . $name, $s ? [$s->id] : []);
    }
    private function admit(ExamSession $s, mixed $token, ?string $browser = null): ExamSessionAdmission
    {
        return $this->admission()->admit($this->student, $s->id, $browser ?? $this->browser, $token, self::DESKTOP);
    }
    private function assertNoGrant(): void
    {
        $this->assertDatabaseCount('exam_session_admissions', 0);
    }

    private function granted(): array
    {
        [$s, $token] = $this->ready();
        return [$s, $this->admit($s, $token)];
    }
    private function attempts(): ExamAttemptService
    {
        return app(ExamAttemptService::class);
    }
    private function recovery(): ExamRecoveryService
    {
        return app(ExamRecoveryService::class);
    }
    private function prepared(ExamSession $s): array
    {
        return $this->attempts()->prepare($this->student, $s->id, $this->browser, self::DESKTOP);
    }
    private function ticket(ExamSession $s, string $browser): ExamAdmissionRecovery
    {
        return $this->recovery()->request($this->student, $s->id, $browser, self::DESKTOP, ['reason' => 'Komputer bermasalah']);
    }
    private function decision(): array
    {
        return ['reason' => 'Identitas dan referensi diperiksa', 'confirm' => 1];
    }
    private function staffUrl(string $action, ?ExamAdmissionRecovery $r = null, string $prefix = 'admin'): string
    {
        return route($prefix . '.exam-recoveries.' . $action, $r ? [$r->id] : []);
    }
    private function switchBrowser(string $browser): void
    {
        $this->withCookie(config('session.cookie'), $browser);
    }

    private function runPractice(bool $start = true): array
    {
        [$s, $g] = $this->granted();
        $this->prepared($s);
        $a = ExamAttempt::query()->sole();
        if ($start)
            $this->postJson($this->url('practice.start', $s), ['attempt_id' => $a->id, 'confirm' => 1])->assertRedirect($this->url('practice', $s));
        return [$s, $a->fresh(), $g];
    }

    private function configure(bool $shuffleQ = false, bool $shuffleA = false, string $mode = 'free'): void
    {
        $this->package = $this->config->save($this->admin, $this->package->id, $this->ref($this->package) + [
            'class_ids' => [$this->classId],
            'duration_minutes' => 90,
            'submit_mode' => 'flexible',
            'navigation_mode' => $mode,
            'scoring_mode' => 'regular',
            'weight_mode' => 'equal',
            'shuffle_questions' => $shuffleQ ? '1' : '0',
            'shuffle_answers' => $shuffleA ? '1' : '0',
            'show_result' => '0',
            'violation_tolerance' => 2
        ]);
    }
    private function mainTypes(array $types): array
    {
        $ids = [];
        foreach ($types as $i => $type)
            $ids[] = $this->version($this->question($type, 'Utama ' . ($i + 1)))->id;
        $this->package = app(ExamQuestionService::class)->save($this->admin, $this->package->id, $this->ref($this->package) + [
            'selection' => json_encode(array_map(fn($id) => ['version_id' => (string) $id, 'weight_points' => 1], $ids), JSON_THROW_ON_ERROR)
        ]);
        return $ids;
    }
    private function completePractice(): array
    {
        [$s, $a, $g] = $this->runPractice();
        $this->postJson($this->url('practice.finish', $s), ['attempt_id' => $a->id, 'revision' => $a->practice_revision, 'confirm' => 1])->assertRedirect();
        return [$s, $a->fresh(), $g];
    }
    private function startData(ExamAttempt $a): array
    {
        return ['attempt_id' => $a->id, 'confirm' => 1];
    }
    private function main(bool $start = true): array
    {
        [$s, $a, $g] = $this->completePractice();
        if ($start)
            $this->postJson($this->url('main.start', $s), $this->startData($a))->assertRedirect($this->url('main', $s));
        return [$s, $a->fresh(), $g];
    }
    private function mainEngine(): MainExamEngineService
    {
        return app(MainExamEngineService::class);
    }
    private function viewMain(ExamSession $s, ?int $pos = null): array
    {
        return $this->mainEngine()->show($this->student, $s->id, $this->browser, self::DESKTOP, $pos);
    }
    private function mainUrl(ExamSession $s, int $pos): string
    {
        return route('student.exam-sessions.main', [$s->id, $pos]);
    }
    private function answerUrl(ExamSession $s, int $pos): string
    {
        return route('student.exam-sessions.main.answer', [$s->id, $pos]);
    }
    private function answerData(ExamAttempt $a, mixed $value, string $action = 'save'): array
    {
        return ['attempt_id' => $a->id, 'revision' => $a->main_revision, 'answer' => $value, 'action' => $action];
    }
    private function snapshot(ExamAttempt $a): \Illuminate\Support\Collection
    {
        return ExamAttemptQuestion::query()->where('exam_attempt_id', $a->id)->orderBy('position')->get();
    }
    private function saveMain(ExamSession $s, ExamAttempt $a, int $pos, mixed $value, string $action = 'save'): void
    {
        $this->postJson($this->answerUrl($s, $pos), $this->answerData($a, $value, $action))
            ->assertRedirect($this->mainUrl($s, $action === 'next' ? $pos + 1 : $pos));
    }
    private function syncUrl(ExamSession $s, int $pos = 1): string
    {
        return route('student.exam-sessions.main.sync', [$s->id, $pos]);
    }
    private function payload(ExamAttempt $a, mixed $answer = 'item_01', bool $flagged = false, string $action = 'save', ?int $target = null): array
    {
        return [
            'attempt_id' => $a->id,
            'revision' => $a->main_revision,
            'request_id' => (string) Str::uuid(),
            'answer' => $answer,
            'flagged' => $flagged,
            'action' => $action,
            'target' => $target
        ];
    }
    private function sendSync(ExamSession $s, array $data, int $pos = 1): \Illuminate\Testing\TestResponse
    {
        return $this->postJson($this->syncUrl($s, $pos), $data);
    }
    private function securityUrl(ExamSession $s): string
    {
        return route('student.exam-sessions.main.security.report', $s->id);
    }
    private function eventData(ExamAttempt $a, string $kind = 'fullscreen_exit'): array
    {
        return ['attempt_id' => $a->id, 'epoch' => $a->security_epoch, 'event_id' => (string) Str::uuid(), 'kind' => $kind];
    }
    private function report(ExamSession $s, ExamAttempt $a, string $kind = 'fullscreen_exit'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson($this->securityUrl($s), $this->eventData($a->fresh(), $kind));
    }
    private function tickAfter(int $seconds): void
    {
        $this->travelTo(now('UTC')->copy()->addSeconds($seconds));
    }
    private function staffSecurity(string $action, ?ExamAttempt $a = null, string $prefix = 'admin'): string
    {
        return route($prefix . '.exam-security.' . $action, $a ? [$a->id] : []);
    }
    private function unblockData(ExamAttempt $a): array
    {
        return ['epoch' => $a->security_epoch, 'reason' => 'Identitas dan kondisi diperiksa', 'confirm' => 1];
    }
    private function tolerance(int $n): void
    {
        $this->package = $this->config->save($this->admin, $this->package->id, $this->ref($this->package) + [
            'class_ids' => [$this->classId],
            'duration_minutes' => 90,
            'submit_mode' => 'flexible',
            'navigation_mode' => 'free',
            'scoring_mode' => 'regular',
            'weight_mode' => 'equal',
            'shuffle_questions' => '0',
            'shuffle_answers' => '0',
            'show_result' => '0',
            'violation_tolerance' => $n
        ]);
    }
    private function blocked(): array
    {
        $this->tolerance(0);
        [$s, $a, $g] = $this->main();
        $this->report($s, $a)->assertOk()->assertJsonPath('blocked', true);
        return [$s, $a->fresh(), $g];
    }
    private function submission(): ExamSubmissionService
    {
        return app(ExamSubmissionService::class);
    }
    private function submitData(ExamAttempt $a, string $intent = 'manual'): array
    {
        return ['attempt_id' => $a->id, 'revision' => $a->main_revision, 'intent' => $intent, 'confirm' => 1];
    }
    private function sendSubmit(ExamSession $s, ExamAttempt $a, string $intent = 'manual'): \Illuminate\Testing\TestResponse
    {
        return $this->postJson($this->url('main.submit', $s), $this->submitData($a, $intent));
    }
    private function rule(string $mode, ?int $minimum = null): void
    {
        $data = $this->ref($this->package) + [
            'class_ids' => [$this->classId],
            'duration_minutes' => 90,
            'submit_mode' => $mode,
            'navigation_mode' => 'free',
            'scoring_mode' => 'regular',
            'weight_mode' => 'equal',
            'shuffle_questions' => '0',
            'shuffle_answers' => '0',
            'show_result' => '0',
            'violation_tolerance' => 2
        ];
        if ($minimum !== null)
            $data['minimum_submit_minutes'] = $minimum;
        $this->package = $this->config->save($this->admin, $this->package->id, $data);
    }
    private function twoExams(): array
    {
        $p = $this->publishPackage();
        $p2 = $this->publishPackage($this->package());
        $s = $this->save(['version_refs' => [$this->versionRef($p), $this->versionRef($p2)], 'ends_at' => '2026-12-02T12:00']);
        $s = $this->sessions->schedule($this->admin, $s->id, $this->scheduleData($s));
        $r = $this->issue($s);
        $this->travelTo(Carbon::parse('2026-12-02 01:00:00', 'UTC'));
        $this->admit($s, $r['token']);
        $this->prepared($s);
        $a = ExamAttempt::query()->sole();
        $this->postJson($this->url('practice.start', $s), $this->startData($a))->assertRedirect();
        $this->postJson($this->url('practice.finish', $s), ['attempt_id' => $a->id, 'revision' => $a->fresh()->practice_revision, 'confirm' => 1])->assertRedirect();
        $this->postJson($this->url('main.start', $s), $this->startData($a))->assertRedirect();
        return [$s, $a->fresh()];
    }
    public function test_main_page_has_submission_rule_and_completion_route(): void
    {
        [$s, $a] = $this->main();
        $this->get($this->url('main', $s))->assertOk()->assertSee('Kumpulkan Ujian')
            ->assertSee($this->url('main.submit', $s))->assertSee('data-submit-threshold="5400"', false);
        $this->get($this->url('completion', $s))->assertOk()->assertSee('Sedang berlangsung')->assertDontSee('Pertanyaan contoh.');
        $this->assertSame('in_progress', $a->fresh()->status);
    }
    public function test_flexible_submit_uses_server_time_and_preserves_answers_flags_receipts(): void
    {
        [$s, $a] = $this->main();
        $this->sendSync($s, $this->payload($a, 'item_01', true))->assertOk();
        $a = $a->fresh();
        $q = $this->snapshot($a)->sole()->getRawOriginal();
        $this->tickAfter(10);
        $this->sendSubmit($s, $a)->assertOk()->assertJsonPath('status', 'submitted')->assertJsonPath('revision', $a->main_revision + 1);
        $this->assertSame('2026-12-02 01:00:10', $a->fresh()->submitted_at->format('Y-m-d H:i:s'));
        $this->assertSame($q, $this->snapshot($a)->sole()->getRawOriginal());
        $this->assertDatabaseCount('exam_main_sync_receipts', 1);
    }
    public function test_submit_allows_blank_answers_without_fabricating_answers(): void
    {
        [$s, $a] = $this->main();
        $this->sendSubmit($s, $a)->assertOk();
        $this->assertNull($this->snapshot($a)->sole()->answer);
        $this->assertSame('submitted', $a->fresh()->status);
    }
    public function test_submit_is_idempotent_even_with_old_revision(): void
    {
        [$s, $a] = $this->main();
        $r = $this->sendSubmit($s, $a)->assertOk()->json();
        $this->tickAfter(5);
        $this->assertSame($r, $this->sendSubmit($s, $a)->assertOk()->json());
        $this->assertDatabaseCount('exam_attempts', 1);
    }
    public function test_minimum_rejects_before_boundary_and_accepts_at_boundary(): void
    {
        $this->rule('minimum', 30);
        [$s, $a] = $this->main();
        $this->tickAfter(1799);
        $this->sendSubmit($s, $a)->assertUnprocessable()->assertJsonValidationErrors('submit');
        $this->assertNull($a->fresh()->submitted_at);
        $this->tickAfter(1);
        $this->sendSubmit($s, $a)->assertOk()->assertJsonPath('status', 'submitted');
    }
    public function test_blocking_rejects_manual_and_auto_submits_at_deadline(): void
    {
        $this->rule('blocking');
        [$s, $a] = $this->main();
        $this->get($this->url('main', $s))->assertOk()->assertSee('data-submit-threshold="-1"', false);
        $this->sendSubmit($s, $a)->assertUnprocessable()->assertJsonValidationErrors('submit');
        $this->travelTo($a->main_deadline_at);
        $this->sendSubmit($s, $a)->assertOk()->assertJsonPath('status', 'auto_submitted');
    }
    public function test_timeout_intent_cannot_submit_early_even_flexible(): void
    {
        [$s, $a] = $this->main();
        $this->sendSubmit($s, $a, 'timeout')->assertStatus(409);
        $this->assertNull($a->fresh()->submitted_at);
    }
    public function test_submit_rejects_unknown_fields_confirmation_and_intent(): void
    {
        [$s, $a] = $this->main();
        $d = $this->submitData($a);
        $this->postJson($this->url('main.submit', $s), $d + ['answer' => 'item_01'])->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->postJson($this->url('main.submit', $s), array_replace($d, ['confirm' => 0]))->assertUnprocessable()->assertJsonValidationErrors('confirm');
        $this->postJson($this->url('main.submit', $s), array_replace($d, ['intent' => 'force']))->assertUnprocessable()->assertJsonValidationErrors('intent');
    }
    public function test_stale_submit_does_not_discard_new_answer(): void
    {
        [$s, $a] = $this->main();
        $this->sendSync($s, $this->payload($a))->assertOk();
        $this->sendSubmit($s, $a)->assertStatus(409);
        $this->assertNull($a->fresh()->submitted_at);
        $this->assertSame(['item_01'], $this->snapshot($a)->sole()->answer);
        $this->sendSubmit($s, $a->fresh())->assertOk();
    }
    public function test_submission_requires_main_start(): void
    {
        [$s, $a] = $this->main(false);
        $this->postJson($this->url('main.submit', $s), ['attempt_id' => $a->id, 'revision' => 1, 'intent' => 'manual', 'confirm' => 1])->assertStatus(409);
        $this->assertSame('practice_completed', $a->fresh()->status);
    }
    public function test_blocked_manual_submit_rejected_but_timeout_allowed(): void
    {
        [$s, $a] = $this->blocked();
        $this->sendSubmit($s, $a)->assertStatus(423);
        $this->travelTo($a->main_deadline_at);
        $this->sendSubmit($s, $a, 'timeout')->assertOk()->assertJsonPath('status', 'auto_submitted');
        $this->assertNotNull($a->fresh()->blocked_at);
        $this->assertSame(1, $a->fresh()->violation_total);
    }
    public function test_late_timeout_uses_original_deadline_and_ignores_stale_revision(): void
    {
        [$s, $a] = $this->main();
        $this->sendSync($s, $this->payload($a))->assertOk();
        $this->travelTo($a->main_deadline_at->addMinutes(8));
        $this->sendSubmit($s, $a, 'timeout')->assertOk();
        $this->assertTrue($a->main_deadline_at->equalTo($a->fresh()->submitted_at));
        $this->assertSame(['item_01'], $this->snapshot($a)->sole()->answer);
    }
    public function test_other_browser_cannot_submit_or_read_completion(): void
    {
        [$s, $a] = $this->main();
        $this->switchBrowser(Str::random(40));
        $this->sendSubmit($s, $a)->assertForbidden();
        $this->getJson($this->url('completion', $s))->assertForbidden();
        $this->assertNull($a->fresh()->submitted_at);
    }
    public function test_other_student_staff_and_foreign_student_cannot_submit(): void
    {
        [$s, $a] = $this->main();
        $this->actingAs($this->studentIn($this->classId));
        $this->sendSubmit($s, $a)->assertNotFound();
        $foreign = School::factory()->create();
        config(['cbt.school_code' => $foreign->code]);
        $this->actingAs(User::factory()->for($foreign)->student()->create());
        $this->getJson($this->url('completion', $s))->assertNotFound();
        config(['cbt.school_code' => $this->school->code]);
        $this->actingAs($this->admin);
        $this->sendSubmit($s, $a)->assertForbidden();
    }
    public function test_wrong_attempt_id_is_scoped_to_owner_and_session(): void
    {
        [$s, $a] = $this->main();
        $this->postJson($this->url('main.submit', $s), array_replace($this->submitData($a), ['attempt_id' => $a->id + 99]))->assertNotFound();
        $this->assertNull($a->fresh()->submitted_at);
    }
    public function test_scheduler_does_not_finalize_before_deadline(): void
    {
        [$s, $a] = $this->main();
        $this->travelTo($a->main_deadline_at->subSecond());
        $this->artisan('cbt:finalize-exams')->expectsOutput('Main: 0 | Practice: 0 | Failed: 0')->assertExitCode(0);
        $this->assertSame('in_progress', $a->fresh()->status);
    }
    public function test_scheduler_finalizes_without_request_even_after_session_end_and_license_expiry(): void
    {
        [$s, $a] = $this->main();
        $this->sendSync($s, $this->payload($a))->assertOk();
        $this->licenseUntil('2026-12-01');
        $this->travelTo($s->ends_at->addMinute());
        $this->artisan('cbt:finalize-exams')->expectsOutput('Main: 1 | Practice: 0 | Failed: 0')->assertExitCode(0);
        $this->assertSame('auto_submitted', $a->fresh()->status);
        $this->assertTrue($a->main_deadline_at->equalTo($a->fresh()->submitted_at));
        $this->assertSame(['item_01'], $this->snapshot($a)->sole()->answer);
    }
    public function test_scheduler_finalizes_blocked_attempt_and_repeated_run_is_noop(): void
    {
        [$s, $a] = $this->blocked();
        $this->travelTo($a->main_deadline_at);
        $this->artisan('cbt:finalize-exams')->assertExitCode(0);
        $f = $a->fresh();
        $this->artisan('cbt:finalize-exams')->expectsOutput('Main: 0 | Practice: 0 | Failed: 0')->assertExitCode(0);
        $this->assertSame('auto_submitted', $f->status);
        $this->assertSame($f->main_revision, $a->fresh()->main_revision);
        $this->assertNotNull($a->fresh()->blocked_at);
        $this->assertDatabaseCount('exam_security_events', 1);
    }
    public function test_scheduler_finishes_practice_only_and_never_creates_main(): void
    {
        [$s, $a] = $this->runPractice();
        $this->travelTo($a->practice_deadline_at->addSecond());
        $this->artisan('cbt:finalize-exams')->expectsOutput('Main: 0 | Practice: 1 | Failed: 0')->assertExitCode(0);
        $f = $a->fresh();
        $this->assertSame('practice_completed', $f->status);
        $this->assertSame('timeout', $f->practice_finish_reason);
        $this->assertTrue($a->practice_deadline_at->equalTo($f->practice_finished_at));
        $this->assertNull($f->submitted_at);
        $this->assertNull($f->main_started_at);
    }
    public function test_never_started_main_not_fabricated_after_session_end(): void
    {
        [$s, $a] = $this->runPractice(false);
        $this->travelTo($s->ends_at->addMinute());
        $this->artisan('cbt:finalize-exams')->expectsOutput('Main: 0 | Practice: 0 | Failed: 0')->assertExitCode(0);
        $this->assertSame('prepared', $a->fresh()->status);
        $this->assertNull($a->fresh()->submitted_at);
        $this->get($this->url('completion', $s))->assertOk()->assertSee('Sesi Tidak Terbuka')->assertDontSee('Seluruh Ujian Selesai');
    }
    public function test_terminal_locks_main_answer_sync_media_and_start(): void
    {
        [$s, $a] = $this->main();
        $d = $this->payload($a);
        $this->sendSync($s, $d)->assertOk();
        $this->sendSubmit($s, $a->fresh())->assertOk();
        $this->postJson($this->answerUrl($s, 1), $this->answerData($a->fresh(), 'item_02'))->assertStatus(409);
        $this->sendSync($s, $d)->assertStatus(409);
        $this->postJson($this->url('main.start', $s), $this->startData($a))->assertStatus(409);
        $q = $this->snapshot($a)->sole();
        $this->getJson(route('student.exam-sessions.main.media', [$s->id, $q->question_version_id, 999]))->assertStatus(409);
        $this->assertSame(['item_01'], $q->answer);
        $this->get($this->url('main', $s))->assertRedirect($this->url('completion', $s));
    }
    public function test_next_exam_requires_new_preparation_and_practice_and_old_submit_cannot_affect_it(): void
    {
        [$s, $a] = $this->twoExams();
        $this->sendSubmit($s, $a)->assertOk();
        $this->get($this->url('completion', $s))->assertOk()->assertSee('Persiapan Ujian Berikutnya');
        $this->assertDatabaseCount('exam_attempts', 1);
        $this->prepared($s);
        $b = ExamAttempt::query()->where('id', '!=', $a->id)->sole();
        $this->assertSame('prepared', $b->status);
        $this->assertNull($b->practice_started_at);
        $this->assertNull($b->main_started_at);
        $this->sendSubmit($s, $a)->assertOk()->assertJsonPath('attempt_id', $a->id);
        $this->assertSame('prepared', $b->fresh()->status);
        $this->postJson($this->url('main.start', $s), $this->startData($b))->assertStatus(409);
        $this->postJson($this->url('practice.start', $s), $this->startData($b))->assertRedirect();
        $this->postJson($this->url('practice.finish', $s), ['attempt_id' => $b->id, 'revision' => $b->fresh()->practice_revision, 'confirm' => 1])->assertRedirect();
        $this->postJson($this->url('main.start', $s), $this->startData($b))->assertRedirect();
        $this->sendSubmit($s, $b->fresh())->assertOk();
        $this->get($this->url('completion', $s))->assertOk()->assertSee('Seluruh Ujian Selesai');
        $this->assertDatabaseCount('exam_attempts', 2);
    }
    public function test_progress_after_first_deadline_allows_next_if_time_sufficient(): void
    {
        [$s, $a] = $this->twoExams();
        $this->travelTo($a->main_deadline_at);
        $this->artisan('cbt:finalize-exams')->assertExitCode(0);
        $r = $this->submission()->progress($this->student, $s->id, $this->browser, self::DESKTOP);
        $this->assertFalse($r['complete']);
        $this->assertTrue($r['can_prepare']);
        $this->assertSame('auto_submitted', $r['exams'][0]['status']);
        $second = $s->exams()->where('position', 2)->with('examVersion')->firstOrFail();
        $this->get($this->url('preparation', $s))->assertOk()->assertSee($second->examVersion->title);
        $this->assertSame(2, $this->prepared($s)['position']);
    }
    public function test_completion_is_read_only_after_session_end_and_hides_internal_data(): void
    {
        [$s, $a, $g] = $this->main();
        $this->sendSubmit($s, $a)->assertOk();
        $this->travelTo($s->ends_at->addMinute());
        $this->get($this->url('completion', $s))->assertOk()->assertSee('Seluruh Ujian Selesai')->assertDontSee('Pertanyaan contoh.')->assertDontSee($g->browser_hash)->assertDontSee('scoring_config');
        $this->assertDatabaseCount('exam_attempts', 1);
        $this->assertSame('submitted', $a->fresh()->status);
    }
    public function test_failed_finalization_rolls_back_and_scheduler_reports_failure(): void
    {
        [$s, $a] = $this->main();
        $this->travelTo($a->main_deadline_at);
        ExamAttempt::updating(fn() => throw new \RuntimeException('Injected finalization failure'));
        $this->artisan('cbt:finalize-exams')->expectsOutput('Main: 0 | Practice: 0 | Failed: 1')->assertExitCode(1);
        $this->assertSame('in_progress', $a->fresh()->status);
        $this->assertNull($a->fresh()->submitted_at);
        $this->assertSame($a->main_revision, $a->fresh()->main_revision);
    }
}