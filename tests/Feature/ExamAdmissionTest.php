<?php
namespace Tests\Feature;

use App\Models\{ExamPackage, ExamPeriod, ExamSession, ExamSessionAdmission, ExamVersion, Question, QuestionVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService, ExamQuestionService, ExamPracticeService, ExamSessionService, ExamLifecycleService, ExamAdmissionService};
use App\Services\Questions\{QuestionBankService, ObjectiveQuestionService, WrittenQuestionService, QuestionPublicationService, DraftRevision};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ExamAdmissionTest extends TestCase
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

        $this->withCookie(config('session.cookie'), $this->browser);
        $this->withCredentials();

        $this->withHeader('User-Agent', self::DESKTOP);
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

    public function test_student_dashboard_shows_identity_and_empty_list_without_shortcuts(): void
    {
        $this->get(route('student.dashboard'))->assertOk()->assertSee($this->student->name)
            ->assertSee('Belum ada jadwal ujian')
            ->assertDontSee(route('student.exam-cards.index'))->assertDontSee(route('results.student.index'));
        $this->get($this->url('index'))->assertOk()->assertSee('Belum ada jadwal ujian');
        $this->assertNoGrant();
    }
    public function test_only_scheduled_enrolled_sessions_are_visible(): void
    {
        $s = $this->scheduled();
        $p = $this->publishPackage($this->package());
        $draft = $this->save([
            'code' => 'DRAFT-SECRET',
            'name' => 'Rencana Rahasia',
            'version_refs' => [$this->versionRef($p)],
            'starts_at' => '2026-12-02T10:00',
            'ends_at' => '2026-12-02T12:00'
        ]);
        $this->get($this->url('index'))->assertOk()->assertSee($s->code)->assertDontSee('Rencana Rahasia');
        $this->get($this->url('show', $draft))->assertNotFound();
    }
    public function test_detail_shows_wib_and_order_without_question_content(): void
    {
        [$s, $token] = $this->ready(false);
        $this->get($this->url('show', $s))->assertOk()->assertSee('02/12/2026 08:00')->assertSee('Sesi belum dimulai')
            ->assertSee('Paket contoh')->assertDontSee('Pertanyaan contoh.')->assertDontSee($token)->assertDontSee($s->token_hash);
        $this->assertNoGrant();
    }
    public function test_other_student_cannot_read_or_join_session(): void
    {
        [$s, $token] = $this->ready();
        $other = $this->studentIn($this->classId);
        $this->actingAs($other);
        $this->get($this->url('index'))->assertOk()->assertSee('Belum ada jadwal ujian');
        $this->get($this->url('show', $s))->assertNotFound();
        $this->postJson($this->url('admit', $s), ['token' => $token])->assertNotFound();
        $this->assertNoGrant();
    }
    public function test_foreign_school_student_cannot_access_session(): void
    {
        [$s, $token] = $this->ready();
        $school = School::factory()->create();
        config(['cbt.school_code' => $school->code]);
        $this->actingAs(User::factory()->for($school)->student()->create());
        $this->get($this->url('show', $s))->assertNotFound();
        $this->postJson($this->url('admit', $s), ['token' => $token])->assertNotFound();
        $this->assertNoGrant();
    }
    public function test_staff_roles_cannot_use_student_admission(): void
    {
        [$s, $token] = $this->ready();
        foreach ([$this->admin, $this->teacher] as $actor) {
            $this->actingAs($actor)->getJson($this->url('show', $s))->assertForbidden();
            $this->postJson($this->url('admit', $s), ['token' => $token])->assertForbidden();
        }
        $this->assertNoGrant();
    }
    public function test_early_access_is_rejected(): void
    {
        [$s, $token] = $this->ready(false);
        $this->postJson($this->url('admit', $s), ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors('session');
        $this->assertNoGrant();
    }
    public function test_end_is_exclusive_and_session_cannot_be_joined(): void
    {
        [$s, $token] = $this->ready();
        $this->travelTo(Carbon::parse('2026-12-02 03:00:00', 'UTC'));
        $this->postJson($this->url('admit', $s), ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors('session');
        $this->assertNoGrant();
    }
    public function test_draft_and_cancelled_sessions_cannot_be_joined(): void
    {
        $s = $this->publishedPlan();
        $r = $this->issue($s);
        $this->postJson($this->url('admit', $s), ['token' => $r['token']])->assertNotFound();
        $this->sessions->cancel($this->admin, $s->id, ['revision' => $r['session']->revision, 'confirm' => 1]);
        $this->postJson($this->url('admit', $s), ['token' => $r['token']])->assertNotFound();
        $this->assertNoGrant();
    }
    public function test_correct_token_creates_one_hashed_browser_binding(): void
    {
        [$s, $token] = $this->ready();
        $this->postJson($this->url('admit', $s), ['token' => strtolower($token)])->assertRedirect($this->url('preparation', $s));
        $grant = ExamSessionAdmission::query()->sole();
        $this->assertSame($this->student->id, (int) $grant->student_id);
        $this->assertSame($s->id, (int) $grant->exam_session_id);
        $this->assertSame(hash_hmac('sha256', $this->browser, (string) config('app.key')), $grant->browser_hash);
        $this->assertArrayNotHasKey('browser_hash', $grant->toArray());
        $this->assertSame('2026-12-02 01:00:00', $grant->admitted_at->format('Y-m-d H:i:s'));
    }
    public function test_wrong_and_malformed_tokens_are_rejected(): void
    {
        [$s, $token] = $this->ready();
        $wrong = $token === 'AAAAAAAAAAAA' ? 'BBBBBBBBBBBB' : 'AAAAAAAAAAAA';
        foreach ([$wrong, 'bad', [], null] as $value) {
            $this->postJson($this->url('admit', $s), ['token' => $value])->assertUnprocessable()->assertJsonValidationErrors('token');
        }
        $this->postJson($this->url('admit', $s), ['token' => $token, 'student_id' => 999, 'browser_hash' => 'forged'])->assertUnprocessable()->assertJsonValidationErrors('request');
        $this->assertNoGrant();
    }

    public function test_dashboard_token_modal_keeps_errors_and_returns_preparation_after_valid_token(): void
    {
        [$session, $token] = $this->ready();
        $headers = ['X-CBT-Dashboard'=>'1'];
        $this->get(route('student.dashboard'))->assertOk()->assertSee('Mulai Mengerjakan')->assertDontSee($token);
        $this->postJson($this->url('admit',$session),['token'=>'000000000000'],$headers)
            ->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertNoGrant();
        $this->postJson($this->url('admit',$session),['token'=>$token],$headers)->assertOk()
            ->assertExactJson(['next'=>$this->url('preparation',$session)])->assertDontSee($token);
        $this->assertDatabaseCount('exam_session_admissions',1);
        $this->assertDatabaseCount('exam_attempts',0);
    }
    public function test_expired_token_at_exact_boundary_is_rejected(): void
    {
        [$s, $token] = $this->ready();
        $this->travelTo(Carbon::parse('2026-12-02 01:15:00', 'UTC'));
        $this->postJson($this->url('admit', $s), ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertNoGrant();
    }
    public function test_rotated_token_old_fails_new_succeeds(): void
    {
        [$s, $old] = $this->ready();
        $new = $this->issue($s)['token'];
        $this->postJson($this->url('admit', $s), ['token' => $old])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->postJson($this->url('admit', $s), ['token' => $new])->assertRedirect($this->url('preparation', $s));
        $this->assertDatabaseCount('exam_session_admissions', 1);
    }
    public function test_no_token_issued_and_not_yet_valid_are_rejected(): void
    {
        $s = $this->scheduled();
        $this->travelTo(Carbon::parse('2026-12-02 01:00:00', 'UTC'));
        $this->postJson($this->url('admit', $s), ['token' => 'AAAAAAAAAAAA'])->assertUnprocessable()->assertJsonValidationErrors('token');
        $r = $this->issue($s);
        DB::table('exam_sessions')->where('id', $s->id)->update(['token_valid_from' => '2026-12-02 01:05:00']);
        $this->postJson($this->url('admit', $s), ['token' => $r['token']])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->assertNoGrant();
    }
    public function test_same_browser_retry_and_rotation_do_not_create_new_grant(): void
    {
        [$s, $token] = $this->ready();
        $first = $this->admit($s, $token);
        $this->issue($s);
        $this->travelTo(Carbon::parse('2026-12-02 01:16:00', 'UTC'));
        $again = $this->admit($s, null);
        $this->assertSame($first->id, $again->id);
        $this->assertDatabaseCount('exam_session_admissions', 1);
        $this->get($this->url('preparation', $s))->assertOk()->assertSee('Akses terverifikasi');
    }
    public function test_other_browser_cannot_replace_grant_even_with_fresh_token(): void
    {
        [$s, $token] = $this->ready();
        $first = $this->admit($s, $token);
        $new = $this->issue($s)['token'];
        $this->withCookie(config('session.cookie'), Str::random(40));
        $this->postJson($this->url('admit', $s), ['token' => $new])->assertStatus(409);
        $this->getJson($this->url('preparation', $s))->assertForbidden();
        $this->assertSame($first->browser_hash, $first->fresh()->browser_hash);
        $this->assertDatabaseCount('exam_session_admissions', 1);
    }
    public function test_preparation_requires_grant_and_escapes_instructions(): void
    {
        // Set plain text instructions before publication; Blade must escape them.
        $v = $this->exam($this->package);
        $pc = $v->practice_config;
        $pc['instructions'] = '<script>alert(1)</script>';
        $v->practice_config = $pc;
        $v->save();
        [$s, $token] = $this->ready();
        $this->getJson($this->url('preparation', $s))->assertForbidden();
        $this->admit($s, $token);
        $this->get($this->url('preparation', $s))->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('Pertanyaan contoh.')->assertDontSee($token)->assertDontSee($s->token_hash);
    }
    public function test_expired_license_blocks_new_admission(): void
    {
        [$s, $token] = $this->ready();
        $this->licenseUntil('2026-12-01');
        $this->postJson($this->url('admit', $s), ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors('license');
        $this->assertNoGrant();
    }
    public function test_deactivated_student_cannot_obtain_grant(): void
    {
        [$s, $token] = $this->ready();
        DB::table('users')->where('id', $this->student->id)->update(['is_active' => false]);
        // Direct call also exercises fresh-actor authorization independently of route middleware.
        try {
            $this->admit($s, $token);
            $this->fail('Inactive student admitted');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertNoGrant();
    }
    public function test_enrollment_drift_and_inactive_supervisors_are_rechecked(): void
    {
        [$s, $token] = $this->ready();
        DB::table('school_classes')->where('id', $this->classId)->update(['is_active' => false]);
        $this->postJson($this->url('admit', $s), ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors('enrollment');
        DB::table('school_classes')->where('id', $this->classId)->update(['is_active' => true]);
        DB::table('users')->where('id', $this->teacher->id)->update(['is_active' => false]);
        $this->postJson($this->url('admit', $s), ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors('session');
        $this->assertNoGrant();
    }
    public function test_pinned_version_revision_is_rechecked(): void
    {
        [$s, $token] = $this->ready();
        DB::table('exam_session_exams')->where('exam_session_id', $s->id)->increment('planned_revision');
        $this->postJson($this->url('admit', $s), ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors('session');
        $this->assertNoGrant();
    }
    public function test_late_admission_requires_time_for_all_exams_and_practice(): void
    {
        [$s, $token] = $this->ready();
        $this->travelTo(Carbon::parse('2026-12-02 01:26:00', 'UTC'));
        $new = $this->issue($s)['token'];
        $this->postJson($this->url('admit', $s), ['token' => $new])->assertUnprocessable()->assertJsonValidationErrors('session');
        $this->assertNoGrant();
    }
    public function test_obvious_mobile_browser_is_rejected(): void
    {
        [$s, $token] = $this->ready();
        $this->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0) Mobile');
        $this->postJson($this->url('admit', $s), ['token' => $token])->assertUnprocessable()->assertJsonValidationErrors('device');
        $this->assertNoGrant();
    }
    public function test_token_attempts_are_throttled_and_html_error_does_not_flash_token(): void
    {
        [$s, $token] = $this->ready();
        $wrong = $token === 'AAAAAAAAAAAA' ? 'BBBBBBBBBBBB' : 'AAAAAAAAAAAA';
        $this->post($this->url('admit', $s), ['token' => $wrong])->assertRedirect($this->url('show', $s))
            ->assertSessionHasErrors('token')->assertSessionMissing('_old_input.token');
        for ($i = 0; $i < 4; $i++)
            $this->postJson($this->url('admit', $s), ['token' => $wrong])->assertUnprocessable();
        $this->postJson($this->url('admit', $s), ['token' => $token])->assertStatus(429);
        $this->assertNoGrant();
    }
    public function test_admission_pages_are_private_and_utc_misconfiguration_fails_closed(): void
    {
        [$s, $token] = $this->ready();
        $response = $this->get($this->url('show', $s))->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        config(['app.timezone' => 'Asia/Jakarta']);
        $this->postJson($this->url('admit', $s), ['token' => $token])->assertStatus(503);
        $this->assertNoGrant();
    }
}
