<?php
namespace Tests\Feature;

use App\Models\{ExamPackage, ExamPeriod, ExamSession, ExamVersion, Question, QuestionVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService, ExamQuestionService, ExamPracticeService, ExamSessionService, ExamLifecycleService};
use App\Services\Questions\{QuestionBankService, ObjectiveQuestionService, WrittenQuestionService, QuestionPublicationService, DraftRevision};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ExamManagementIntegrationTest extends TestCase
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
        $this->actingAs($this->admin);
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
    private function updateData(ExamSession $s, array $extra = []): array
    {
        $data = $this->data();
        unset($data['exam_period_id'], $data['code']);
        return array_replace($data, ['revision' => $s->revision], $extra);
    }
    private function save(array $extra = []): ExamSession
    {
        return $this->sessions->save($this->admin, null, $this->data($extra));
    }
    private function storeUrl(): string
    {
        return route('admin.exam-sessions.store');
    }
    private function updateUrl(ExamSession $s): string
    {
        return route('admin.exam-sessions.update', $s->id);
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
    private function revisePackage(ExamPackage $p): ExamPackage
    {
        return $this->lifecycle()->revise($this->admin, $p->id, $this->ref($p) + ['confirm' => 1]);
    }
    private function publishUrl(?ExamPackage $p = null): string
    {
        return route('admin.exam-packages.publish', ($p ?? $this->package)->id);
    }
    private function scheduleUrl(ExamSession $s): string
    {
        return route('admin.exam-sessions.schedule', $s->id);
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
    private function snapshot(ExamVersion $v): array
    {
        return [
            'attributes' => $v->getRawOriginal(),
            'classes' => $v->targetClasses()->pluck('school_classes.id')->sort()->values()->all(),
            'main' => $v->questionAssignments()->get(['question_version_id', 'position', 'weight_points'])->toArray(),
            'practice' => $v->practiceAssignments()->get(['question_version_id', 'position'])->toArray()
        ];
    }
    public function test_lifecycle_routes_forms_and_history(): void
    {
        $this->get(route('admin.exam-packages.edit', $this->package->id))->assertOk()->assertSee('Publikasikan Paket');
        $this->post($this->publishUrl(), $this->ref($this->package) + ['confirm' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $v = $this->exam($this->package);
        $this->get(route('admin.exam-packages.edit', $this->package->id))->assertOk()->assertSee('Buat Revisi');
        $this->get(route('admin.exam-packages.versions.index', $this->package->id))->assertOk()->assertSee('Dipublikasikan');
        $this->get(route('admin.exam-packages.versions.show', [$this->package->id, $v->id]))->assertOk()->assertSee('Soal Ujian Utama')->assertSee('Latihan dan Petunjuk');
    }
    public function test_publish_preserves_config_and_assignments_and_increments_revision(): void
    {
        $main = [];
        foreach (\App\Enums\QuestionType::cases() as $type) {
            $qv = $this->version($this->question($type->value, 'Soal ' . $type->value));
            $main[] = ['version_id' => (string) $qv->id, 'weight_points' => 2];
        }
        app(ExamQuestionService::class)->save($this->admin, $this->package->id, $this->ref($this->package) + ['selection' => json_encode($main, JSON_THROW_ON_ERROR)]);
        $old = $this->exam($this->package);
        $snapshot = $this->snapshot($old);
        $v = $this->exam($this->publishPackage());
        $this->assertSame('published', $v->status);
        $this->assertNotNull($v->published_at);
        $this->assertSame($old->draft_revision + 1, $v->draft_revision);
        $this->assertEquals($old->exam_config, $v->exam_config);
        $this->assertEquals($old->practice_config, $v->practice_config);
        foreach (['classes', 'main', 'practice'] as $key)
            $this->assertEquals($snapshot[$key], $this->snapshot($v)[$key]);
    }
    public function test_incomplete_package_and_missing_confirmation_are_rejected(): void
    {
        $p = $this->package(ready: false);
        $this->postJson($this->publishUrl($p), $this->ref($p) + ['confirm' => 1])->assertUnprocessable()->assertJsonValidationErrors('exam_config');
        $this->postJson($this->publishUrl(), $this->ref($this->package))->assertUnprocessable()->assertJsonValidationErrors('confirm');
    }
    public function test_corrupt_config_is_rejected_without_revision_change(): void
    {
        $v = $this->exam($this->package);
        $config = $v->exam_config;
        $config['fullscreen_required'] = false;
        DB::table('exam_versions')->where('id', $v->id)->update(['exam_config' => json_encode($config)]);
        $this->postJson($this->publishUrl(), $this->ref($this->package) + ['confirm' => 1])->assertUnprocessable()->assertJsonValidationErrors('exam_config');
        $this->assertSame($v->draft_revision, $v->fresh()->draft_revision);
        $this->assertTrue($v->fresh()->isDraft());
    }
    public function test_missing_practice_is_rejected(): void
    {
        $this->exam($this->package)->practiceAssignments()->delete();
        $this->postJson($this->publishUrl(), $this->ref($this->package) + ['confirm' => 1])->assertUnprocessable()->assertJsonValidationErrors('package');
    }
    public function test_missing_main_questions_are_rejected(): void
    {
        $this->exam($this->package)->questionAssignments()->delete();
        $this->postJson($this->publishUrl(), $this->ref($this->package) + ['confirm' => 1])->assertUnprocessable()->assertJsonValidationErrors('package');
    }
    public function test_composition_mismatch_blocks_publication(): void
    {
        $v = $this->exam($this->package);
        $config = $v->exam_config;
        $config['weight_mode'] = 'by_type';
        $config['type_weights'] = array_fill_keys(array_column(\App\Enums\QuestionType::cases(), 'value'), 0);
        $config['type_weights']['essay'] = 100;
        DB::table('exam_versions')->where('id', $v->id)->update(['exam_config' => json_encode($config)]);
        $this->postJson($this->publishUrl(), $this->ref($this->package) + ['confirm' => 1])->assertUnprocessable()->assertJsonValidationErrors('package');
    }
    public function test_unpublished_question_reference_blocks_publication(): void
    {
        $qv = $this->exam($this->package)->questionAssignments()->firstOrFail()->questionVersion;
        DB::table('question_versions')->where('id', $qv->id)->update(['status' => 'draft', 'published_at' => null]);
        $this->postJson($this->publishUrl(), $this->ref($this->package) + ['confirm' => 1])->assertUnprocessable()->assertJsonValidationErrors('package');
    }
    public function test_corrupt_question_scoring_blocks_publication(): void
    {
        $qv = $this->exam($this->package)->questionAssignments()->firstOrFail()->questionVersion;
        DB::table('question_versions')->where('id', $qv->id)->update(['scoring_config' => json_encode(['schema_version' => 99])]);
        $this->postJson($this->publishUrl(), $this->ref($this->package) + ['confirm' => 1])->assertUnprocessable()->assertJsonValidationErrors('question');
    }
    public function test_overlap_and_noncontiguous_positions_block_publication(): void
    {
        $v = $this->exam($this->package);
        $main = $v->questionAssignments()->firstOrFail();
        $prep = $v->practiceAssignments()->firstOrFail();
        DB::table('exam_version_practice_questions')->where('id', $prep->id)->update(['question_version_id' => $main->question_version_id]);
        $this->postJson($this->publishUrl(), $this->ref($this->package) + ['confirm' => 1])->assertUnprocessable()->assertJsonValidationErrors('package');
        DB::table('exam_version_practice_questions')->where('id', $prep->id)->update(['question_version_id' => $prep->question_version_id, 'position' => 2]);
        $this->postJson($this->publishUrl(), $this->ref($this->package) + ['confirm' => 1])->assertUnprocessable()->assertJsonValidationErrors('package');
    }
    public function test_published_package_rejects_all_existing_write_routes(): void
    {
        $p = $this->publishPackage();
        $ref = $this->ref($p);
        $snapshot = $this->snapshot($this->exam($p));
        foreach (['update', 'configuration.update', 'questions.update', 'practice.update'] as $action) {
            $this->patchJson(route('admin.exam-packages.' . $action, $p->id), $ref)->assertConflict();
        }
        $this->postJson($this->publishUrl($p), $ref + ['confirm' => 1])->assertConflict();
        $this->assertEquals($snapshot, $this->snapshot($this->exam($p)));
    }
    public function test_revision_copies_all_rows_and_old_version_remains_immutable(): void
    {
        $p = $this->publishPackage();
        $old = $this->exam($p);
        $snapshot = $this->snapshot($old);
        $next = $this->exam($this->revisePackage($p));
        $this->assertSame(2, $next->version_number);
        $this->assertTrue($next->isDraft());
        $this->assertSame(0, $next->draft_revision);
        $this->assertEquals($old->exam_config, $next->exam_config);
        $this->assertEquals($old->practice_config, $next->practice_config);
        foreach (['classes', 'main', 'practice'] as $key)
            $this->assertEquals($snapshot[$key], $this->snapshot($next)[$key]);
        $this->exams->updatePackage($this->admin, $p->id, $this->ref($p) + ['title' => 'Revisi baru', 'description' => null]);
        $this->assertEquals($snapshot, $this->snapshot($old->fresh()));
    }
    public function test_stale_publish_and_repeat_revision_are_rejected(): void
    {
        $oldRef = $this->ref($this->package);
        $this->exams->updatePackage($this->admin, $this->package->id, $oldRef + ['title' => 'Baru']);
        $this->postJson($this->publishUrl(), $oldRef + ['confirm' => 1])->assertConflict();
        $p = $this->publishPackage();
        $ref = $this->ref($p) + ['confirm' => 1];
        $url = route('admin.exam-packages.revise', $p->id);
        $this->post($url, $ref)->assertRedirect()->assertSessionHasNoErrors();
        $this->postJson($url, $ref)->assertConflict();
        $this->assertSame(2, $p->versions()->count());
    }
    public function test_history_is_scoped_to_package_school_and_role(): void
    {
        $p = $this->publishPackage();
        $other = $this->package();
        $this->get(route('admin.exam-packages.versions.show', [$other->id, $this->exam($p)->id]))->assertNotFound();
        $foreign = School::factory()->create();
        $admin = User::factory()->for($foreign)->admin()->create();
        config(['cbt.school_code' => $foreign->code]);
        $this->actingAs($admin)->get(route('admin.exam-packages.versions.index', $p->id))->assertNotFound();
        config(['cbt.school_code' => $this->school->code]);
        $this->actingAs($this->teacher)->get(route('admin.exam-packages.versions.index', $p->id))->assertForbidden();
        $this->actingAs($this->student)->postJson($this->publishUrl($p), $this->ref($p) + ['confirm' => 1])->assertForbidden();
    }
    public function test_schedule_requires_publication_and_fresh_plan(): void
    {
        $s = $this->save();
        $this->postJson($this->scheduleUrl($s), $this->scheduleData($s))->assertUnprocessable()->assertJsonValidationErrors('version_refs');
        $this->publishPackage();
        $this->postJson($this->scheduleUrl($s), $this->scheduleData($s))->assertConflict();
        $s = $this->sessions->save($this->admin, $s->id, $this->updateData($s));
        $this->post($this->scheduleUrl($s), $this->scheduleData($s))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('scheduled', $s->fresh()->status);
    }
    public function test_scheduling_freezes_roster_order_and_clears_planning_token(): void
    {
        $p2 = $this->publishPackage($this->package());
        $this->publishPackage();
        $s = $this->save(['version_refs' => [$this->versionRef($p2), $this->versionRef($this->package)], 'ends_at' => '2026-12-02T12:00']);
        $issued = $this->sessions->issueToken($this->admin, $s->id, ['revision' => $s->revision]);
        $s = $issued['session'];
        $before = $s->participants()->pluck('student_id')->all();
        $ids = $s->exams()->pluck('exam_version_id')->all();
        $s = $this->sessions->schedule($this->admin, $s->id, $this->scheduleData($s));
        $this->assertSame('scheduled', $s->status);
        $this->assertNull($s->token_hash);
        $this->assertEquals($before, $s->participants()->pluck('student_id')->all());
        $this->assertEquals($ids, $s->exams()->pluck('exam_version_id')->all());
        $this->patchJson($this->updateUrl($s), $this->updateData($s))->assertConflict();
        $this->postJson($this->scheduleUrl($s), $this->scheduleData($s))->assertConflict();
    }
    public function test_schedule_rejects_expired_and_missing_license(): void
    {
        $s = $this->publishedPlan();
        $this->licenseUntil('2026-11-30');
        $this->postJson($this->scheduleUrl($s), $this->scheduleData($s))->assertUnprocessable()->assertJsonValidationErrors('license');
        $this->school->license()->delete();
        $this->postJson($this->scheduleUrl($s), $this->scheduleData($s))->assertUnprocessable()->assertJsonValidationErrors('license');
        $this->assertTrue($s->fresh()->isDraft());
    }
    public function test_license_must_cover_session_end_and_past_start_is_rejected(): void
    {
        $s = $this->publishedPlan();
        $this->licenseUntil('2026-12-01');
        $this->postJson($this->scheduleUrl($s), $this->scheduleData($s))->assertUnprocessable()->assertJsonValidationErrors('license');
        $this->licenseUntil('2026-12-02');
        $this->travelTo(Carbon::parse('2026-12-02 01:01:00', 'UTC'));
        $this->postJson($this->scheduleUrl($s), $this->scheduleData($s))->assertUnprocessable()->assertJsonValidationErrors('starts_at');
    }
    public function test_roster_drift_requires_resave_and_is_not_silently_changed(): void
    {
        $s = $this->publishedPlan();
        $before = $s->participants()->count();
        $this->studentIn($this->classId);
        $this->postJson($this->scheduleUrl($s), $this->scheduleData($s))->assertUnprocessable()->assertJsonValidationErrors('session');
        $this->assertSame($before, $s->participants()->count());
        $this->assertTrue($s->fresh()->isDraft());
        $s = $this->sessions->save($this->admin, $s->id, $this->updateData($s));
        $this->post($this->scheduleUrl($s), $this->scheduleData($s))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($before + 1, $s->participants()->count());
    }
    public function test_deactivated_participant_and_supervisor_block_scheduling(): void
    {
        $s = $this->publishedPlan();
        DB::table('users')->where('id', $this->teacher->id)->update(['is_active' => false]);
        $this->postJson($this->scheduleUrl($s), $this->scheduleData($s))->assertUnprocessable()->assertJsonValidationErrors('supervisor_ids');
        DB::table('users')->where('id', $this->teacher->id)->update(['is_active' => true]);
        DB::table('users')->where('id', $this->student->id)->update(['is_active' => false]);
        $this->postJson($this->scheduleUrl($s), $this->scheduleData($s))->assertUnprocessable()->assertJsonValidationErrors('class_ids');
    }
    public function test_scheduled_session_pins_old_version_after_second_publication(): void
    {
        $s = $this->scheduled();
        $old = $s->exams()->firstOrFail();
        $p = $this->revisePackage($this->package);
        $this->publishPackage($p);
        $new = $this->exam($p);
        $this->assertNotEquals($new->id, $old->exam_version_id);
        $this->assertSame($old->exam_version_id, $s->exams()->firstOrFail()->exam_version_id);
        $this->assertSame($old->planned_revision, $old->examVersion->draft_revision);
        $this->get(route('admin.exam-sessions.edit', $s->id))->assertOk()->assertSee('Terjadwal');
    }
    public function test_scheduled_token_rotation_is_hashed_and_bound_to_window(): void
    {
        $s = $this->scheduled();
        $a = $this->sessions->issueToken($this->admin, $s->id, ['revision' => $s->revision]);
        $this->assertTrue(Hash::check($a['token'], $a['session']->token_hash));
        $b = $this->sessions->issueToken($this->admin, $s->id, ['revision' => $a['session']->revision]);
        $this->assertNotSame($a['token'], $b['token']);
        $this->assertFalse(Hash::check($a['token'], $b['session']->token_hash));
        $this->assertLessThanOrEqual($s->ends_at, $b['session']->token_expires_at);
        $this->assertArrayNotHasKey('token_hash', $b['session']->toArray());
    }
    public function test_cancel_scheduled_before_start_but_not_at_start(): void
    {
        $s = $this->scheduled();
        $a = $this->sessions->issueToken($this->admin, $s->id, ['revision' => $s->revision]);
        $s = $a['session'];
        $this->patchJson(route('admin.exam-sessions.cancel', $s->id), $this->scheduleData($s))->assertRedirect();
        $this->assertSame('cancelled', $s->fresh()->status);
        $this->assertNull($s->fresh()->token_hash);
        $s = $this->save(['code' => 'S2']);
        $s = $this->sessions->schedule($this->admin, $s->id, $this->scheduleData($s));
        $this->travelTo(Carbon::parse('2026-12-02 01:00:00', 'UTC'));
        $this->patchJson(route('admin.exam-sessions.cancel', $s->id), $this->scheduleData($s))->assertConflict();
    }
    public function test_schedule_checks_conflicts_again_and_keeps_plan_on_failure(): void
    {
        $s = $this->publishedPlan();
        $p2 = $this->publishPackage($this->package());

        $other = $this->save([
            'code' => 'S2',
            'version_refs' => [$this->versionRef($p2)],
            'starts_at' => '2026-12-02T10:00',
            'ends_at' => '2026-12-02T12:00',
        ]);

        // Simulate inconsistent historical data; schedule must not trust prior checks.
        DB::table('exam_sessions')
            ->where('id', $other->id)
            ->update([
                'starts_at' => '2026-12-02 01:30:00',
            ]);

        $this->postJson(
            $this->scheduleUrl($s),
            $this->scheduleData($s)
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('starts_at');

        $this->assertTrue($s->fresh()->isDraft());
        $this->assertSame($s->revision, $s->fresh()->revision);
    }
    public function test_schedule_rejects_stale_and_protected_inputs_and_non_admin(): void
    {
        $s = $this->publishedPlan();
        $this->postJson($this->scheduleUrl($s), ['revision' => $s->revision + 1, 'confirm' => 1])->assertConflict();
        $this->postJson($this->scheduleUrl($s), $this->scheduleData($s) + ['status' => 'scheduled'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->actingAs($this->teacher)->postJson($this->scheduleUrl($s), $this->scheduleData($s))->assertForbidden();
        $this->actingAs($this->student)->postJson($this->scheduleUrl($s), $this->scheduleData($s))->assertForbidden();
    }
}