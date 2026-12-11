<?php
namespace Tests\Feature;

use App\Models\{ExamPackage, ExamPeriod, ExamSession, ExamVersion, Question, QuestionVersion, School, User};
use App\Services\Academic\{AcademicCalendarService, MasterCatalogService};
use App\Services\Exams\{ExamFoundationService, ExamConfigurationService, ExamQuestionService, ExamPracticeService, ExamLifecycleService, ExamSessionService};
use App\Services\Questions\{QuestionBankService, ObjectiveQuestionService, WrittenQuestionService, QuestionPublicationService, DraftRevision};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Hash, Storage};
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ExamSessionTest extends TestCase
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
            'class_ids' => $period?->isIndependent() ? [] : [$class ?? $this->classId],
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

    private function scheduledSessionForCards(): ExamSession
    {
        $license = $this->school->license()->getRelated()->newInstance();
        $license->forceFill(['expires_on' => '2026-12-15', 'student_limit' => 500]);
        $this->school->license()->save($license);

        $package = app(ExamLifecycleService::class)->publish(
            $this->admin,
            $this->package->id,
            $this->ref($this->package) + ['confirm' => 1]
        );
        $session = $this->save(['version_refs' => [$this->versionRef($package)]]);

        return $this->sessions->schedule($this->admin, $session->id, [
            'revision' => $session->revision,
            'confirm' => 1,
        ]);
    }

    public function test_flexible_sessions_reject_multiple_packages_in_posted_payload(): void
    {
        $second = $this->package();
        $this->postJson($this->storeUrl(), $this->data([
            'timing_mode'=>'flexible','starts_at'=>'2026-12-01','ends_at'=>'2026-12-15',
            'version_refs'=>[$this->versionRef($this->package),$this->versionRef($second)],
        ]))->assertUnprocessable()->assertJsonValidationErrors([
            'version_refs'=>'Sesi fleksibel mendukung satu paket ujian.',
        ]);
        $this->assertDatabaseCount('exam_sessions',0);
    }

    public function test_flexible_independent_session_enrolls_without_class_until_exclusive_cutoff(): void
    {
        $this->school->license()->create(['expires_on'=>'2026-12-15','student_limit'=>2]);
        $period = $this->exams->createPeriod($this->admin, [
            'calendar_mode'=>'independent','code'=>'FLEX','name'=>'Seleksi','starts_on'=>'2026-12-01','ends_on'=>'2026-12-15',
        ]);
        $package = $this->package(period: $period);
        $package = app(ExamLifecycleService::class)->publish($this->admin,$package->id,$this->ref($package) + ['confirm'=>1]);
        $session = $this->save([
            'exam_period_id'=>$period->id,'timing_mode'=>'flexible','starts_at'=>'2026-12-01','ends_at'=>'2026-12-05',
            'version_refs'=>[$this->versionRef($package)],'class_ids'=>[],'enrollment_mode'=>'selected',
        ]);
        $this->assertSame('2026-12-05 17:00:00', $session->ends_at->format('Y-m-d H:i:s'));
        $this->get(route('admin.exam-sessions.edit',$session))->assertOk()->assertDontSee('Kelas Peserta');
        $session = $this->sessions->schedule($this->admin, $session->id,['revision'=>$session->revision,'confirm'=>1]);
        $url = route('admin.exam-sessions.enroll',$session);
        $this->post($url,['name'=>'Peserta Baru','participant_number'=>'0006'])->assertOk();
        $this->assertNull($session->participants()->sole()->school_class_id);
        $this->post($url,['name'=>'Melebihi Kuota','participant_number'=>'0007'])->assertSessionHasErrors('quota');
        $this->post($url,['student_id'=>$this->student->id])->assertSessionHasNoErrors();
        $this->assertSame(2,$session->participants()->count());
        $this->get(route('admin.exam-sessions.edit',$session))->assertOk()->assertSee('Peserta Baru');
        $this->assertDatabaseCount('exam_enrollment_events',2);
        $this->travelTo($session->ends_at);
        $this->post($url,['student_id'=>$this->student->id])->assertSessionHasErrors('enrollment');
    }

    public function test_scheduled_enrollment_rejects_exact_start_and_rolls_back_unqualified_account(): void
    {
        $session = $this->scheduledSessionForCards();
        $other = $this->classB();
        $url = route('admin.exam-sessions.enroll', $session);
        $this->travelTo($session->starts_at->subSecond());
        $this->post($url,['name'=>'Peserta Salah Kelas','nisn'=>'1234000001','gender'=>'L','school_class_id'=>$other])
            ->assertSessionHasErrors('student_id');
        $this->assertDatabaseMissing('users',['nisn'=>'1234000001']);
        $this->travelTo($session->starts_at);
        $this->post($url,['student_id'=>$this->student->id])->assertSessionHasErrors('enrollment');
    }

    public function test_active_token_can_be_revealed_without_rotation_and_legacy_hash_stays_intact(): void
    {
        $session = $this->scheduledSessionForCards();
        $issued = $this->sessions->issueToken($this->admin,$session->id,['revision'=>$session->revision]);
        $session->refresh();
        $this->travelTo($session->token_valid_from);
        $url = route('admin.exam-sessions.token.reveal',$session);
        $this->post($url)->assertOk()->assertSee($issued['token'])->assertHeader('Cache-Control','max-age=0, no-store, private');
        $this->assertDatabaseHas('exam_token_access_events',['exam_session_id'=>$session->id,'action'=>'revealed']);
        $this->assertSame($session->token_hash,$session->fresh()->token_hash);
        $this->assertSame($session->revision,$session->fresh()->revision);
        DB::table('exam_sessions')->where('id',$session->id)->update(['token_ciphertext'=>null]);
        $this->post($url)->assertSessionHasErrors('token');
        $this->assertTrue(Hash::check($issued['token'],$session->fresh()->token_hash));
        $this->travelTo($session->token_expires_at);
        $this->post($url)->assertSessionHasErrors('token');
    }

    public function test_reveal_rejects_ciphertext_from_a_previous_token_generation(): void
    {
        $session = $this->scheduledSessionForCards();
        $this->sessions->issueToken($this->admin,$session->id,['revision'=>$session->revision]);
        $old = $session->fresh();
        $this->travelTo($old->token_valid_from);
        $this->sessions->issueToken($this->admin,$session->id,['revision'=>$old->revision]);
        DB::table('exam_sessions')->where('id',$session->id)->update(['token_ciphertext'=>$old->token_ciphertext]);
        $this->post(route('admin.exam-sessions.token.reveal',$session))->assertSessionHasErrors('token');
        $this->assertDatabaseMissing('exam_token_access_events',['exam_session_id'=>$session->id,'action'=>'revealed']);
    }

    public function test_period_cards_listing_and_legacy_redirect(): void
    {
        $s = $this->scheduledSessionForCards();
        $this->get(route('admin.exam-cards.index', ['period_id' => $this->period->id, 'class_id' => $this->classId]))
            ->assertOk()->assertViewHas('cards', fn($p) => $p->total() === 1 && $p->perPage() === 50);
        $this->get(route('admin.exam-sessions.cards', $s->id))
            ->assertRedirect(route('admin.exam-cards.index', ['period_id' => $this->period->id]));
        $this->get(route('admin.exam-cards.print', ['period' => $this->period->id, 'class_id' => $this->classId]))
            ->assertOk()->assertViewHas('cards', fn($cards) => $cards->count() === 1 && (int) $cards->first()['id'] === (int) $this->student->id);
    }

    public function test_period_cards_student_ownership(): void
    {
        $other = $this->studentIn($this->classId);
        $this->scheduledSessionForCards();
        $this->actingAs($this->student)->get(route('student.exam-cards.print', $this->period->id))
            ->assertOk()->assertViewHas('cards', fn($cards) => $cards->count() === 1 && (int) $cards->first()['id'] === (int) $this->student->id);
        $this->get(route('student.exam-cards.print', ['period' => $this->period->id, 'student' => $other->id]))->assertForbidden();
        $this->get(route('student.exam-cards.print', ['period' => $this->period->id, 'class_id' => $this->classId]))->assertForbidden();
        $this->get(route('student.exam-cards.print', ['period' => $this->period->id, 'batch' => 1]))->assertForbidden();
    }

    public function test_admin_routes_empty_index_and_create_form(): void
    {
        $this->get(route('admin.exam-sessions.index'))->assertOk()->assertSee('Belum ada sesi');
        $this->get(route('admin.exam-sessions.create'))->assertOk()->assertSee('Pilih Periode');
        $this->get(route('admin.exam-sessions.create', ['period_id' => $this->period->id]))->assertOk()->assertSee('Urutan Ujian');
    }
    public function test_session_form_has_version_specific_targets_and_keeps_valid_edit_class(): void
    {
        $otherClass = $this->classB();
        $other = $this->package($otherClass);
        $create = $this->get(route('admin.exam-sessions.create', ['period_id' => $this->period->id]))->assertOk();
        $versions = $create->viewData('versions')->keyBy('id');
        $this->assertSame([$this->classId], $versions[$this->package->latestVersion->id]->targetClasses->modelKeys());
        $this->assertSame([$otherClass], $versions[$other->latestVersion->id]->targetClasses->modelKeys());
        $create->assertSee('Pilih Semua Kelas yang Sesuai');

        $record = $this->save();
        $edit = route('admin.exam-sessions.edit', $record->id);
        $this->get($edit)->assertOk()->assertSee('value="'.$this->classId.'" x-model="classIds"', false);
        $this->assertSame([$this->classId], $record->targetClasses->modelKeys());
        $this->from($edit)->patch(route('admin.exam-sessions.update', $record->id), [
            'revision' => $record->revision, 'class_ids' => [$this->classId],
        ])->assertRedirect($edit)->assertSessionHasInput('class_ids', [$this->classId]);
        $this->assertSame([$this->classId], $record->fresh()->targetClasses->modelKeys());
    }
    public function test_session_creation_pins_order_duration_and_utc(): void
    {
        $p2 = $this->package();
        $s = $this->save(['version_refs' => [$this->versionRef($p2), $this->versionRef($this->package)], 'ends_at' => '2026-12-02T11:10']);
        $this->assertSame('draft', $s->status);
        $this->assertSame('Asia/Jakarta', $s->timezone);
        $this->assertSame('2026-12-02 01:00:00', $s->starts_at->format('Y-m-d H:i:s'));
        $this->assertEquals([$p2->latestVersion->id, $this->package->latestVersion->id], $s->exams->pluck('exam_version_id')->all());
        $this->assertSame([1, 2], $s->exams->pluck('position')->all());
        $this->assertSame(190, $s->exams->sum('main_minutes') + $s->exams->sum('practice_minutes'));
        $this->assertSame($this->ref($p2)['draft_revision'], $s->exams[0]->planned_revision);
        $this->get(route('admin.exam-sessions.edit', $s->id))->assertOk()->assertSee('Peserta Terdaftar');
    }
    public function test_http_create_and_search(): void
    {
        $this->post($this->storeUrl(), $this->data())->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('exam_sessions', 1);
        $this->get(route('admin.exam-sessions.index', ['q' => 'Sesi 1']))->assertOk()->assertSee('Sesi 1');
        $this->get(route('admin.exam-sessions.index', ['q' => 'Tidak ditemukan']))->assertOk()->assertSee('Belum ada sesi');
    }
    public function test_enrollment_snapshots_active_students_and_supports_class_splitting(): void
    {
        $inactive = $this->studentIn($this->classId, false);
        $outside = $this->studentIn($this->classB());
        User::factory()->for($this->school)->student()->create();
        $s = $this->save();
        $this->assertEquals([$this->student->id], $s->participants->pluck('student_id')->all());
        $this->assertEquals([$this->classId], $s->targetClasses->pluck('id')->all());
        $this->assertEquals([$this->teacher->id], $s->supervisors->pluck('id')->all());
        $second = $this->studentIn($this->classId);
        $this->patch($this->updateUrl($s), $this->updateData($s, ['enrollment_mode' => 'selected', 'student_ids' => [$this->student->id]]))->assertRedirect()->assertSessionHasNoErrors();
        $teacher = User::factory()->for($this->school)->teacher()->create();
        $extra = ['code' => 'S2', 'enrollment_mode' => 'selected', 'student_ids' => [$second->id], 'supervisor_ids' => [$teacher->id]];
        $s2 = $this->save($extra);
        $this->assertEquals([$second->id], $s2->participants->pluck('student_id')->all());
        foreach ([$inactive->id, $outside->id] as $id) {
            $this->patchJson($this->updateUrl($s2), $this->updateData($s2, ['enrollment_mode' => 'selected', 'student_ids' => [$id]]))->assertUnprocessable()->assertJsonValidationErrors('student_ids');
        }
    }
    public function test_schedule_must_include_practice_and_all_main_exams(): void
    {
        $this->postJson($this->storeUrl(), $this->data(['ends_at' => '2026-12-02T09:34']))->assertUnprocessable()->assertJsonValidationErrors('ends_at');
        $p2 = $this->package();
        $this->postJson($this->storeUrl(), $this->data(['version_refs' => [$this->versionRef($this->package), $this->versionRef($p2)]]))->assertUnprocessable()->assertJsonValidationErrors('ends_at');
        $this->assertDatabaseCount('exam_sessions', 0);
    }
    public function test_schedule_must_fit_period_and_be_positive(): void
    {
        foreach ([['starts_at' => '2026-11-30T23:00'], ['ends_at' => '2026-12-16T01:00'], ['ends_at' => '2026-12-02T07:00'], ['ends_at' => '2026-12-03T09:00']] as $x)
            $this->postJson($this->storeUrl(), $this->data($x))->assertUnprocessable()->assertJsonValidationErrors('ends_at');
    }
    public function test_invalid_datetime_and_token_ttl_are_rejected(): void
    {
        $this->postJson($this->storeUrl(), $this->data(['starts_at' => '2026-12-02 08:00', 'token_ttl_minutes' => 121]))->assertUnprocessable()->assertJsonValidationErrors(['starts_at', 'token_ttl_minutes']);
    }
    public function test_duplicate_code_is_case_insensitive(): void
    {
        $this->save(['code' => 'S-01']);
        $this->postJson($this->storeUrl(), $this->data(['code' => 's-01']))->assertUnprocessable()->assertJsonValidationErrors('code');
    }
    public function test_duplicate_and_invalid_version_refs_are_rejected(): void
    {
        $ref = $this->versionRef($this->package);

        $this->postJson(
            $this->storeUrl(),
            $this->data([
                'version_refs' => [$ref, $ref],
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('version_refs.0');

        $this->postJson(
            $this->storeUrl(),
            $this->data([
                'version_refs' => ['not-a-ref'],
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('version_refs.0');

        $this->postJson(
            $this->storeUrl(),
            $this->data([
                'version_refs' => [],
            ])
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors('version_refs');
    }
    public function test_unconfigured_package_and_wrong_period_are_rejected(): void
    {
        $empty = $this->package(ready: false);
        $this->postJson($this->storeUrl(), $this->data(['version_refs' => [$this->versionRef($empty)]]))->assertUnprocessable()->assertJsonValidationErrors('version_refs');
        $other = $this->exams->createPeriod($this->admin, ['semester_id' => $this->semesterId, 'code' => 'OTHER', 'name' => 'Other', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-15']);
        $this->postJson($this->storeUrl(), $this->data(['exam_period_id' => $other->id]))->assertUnprocessable()->assertJsonValidationErrors('version_refs');
    }
    public function test_all_classes_must_be_targeted_by_every_package(): void
    {
        $b = $this->classB();
        $this->studentIn($b);
        $other = $this->package($b);
        $this->postJson($this->storeUrl(), $this->data(['version_refs' => [$this->versionRef($this->package), $this->versionRef($other)], 'ends_at' => '2026-12-02T12:00']))->assertUnprocessable()->assertJsonValidationErrors('class_ids');
    }
    public function test_inactive_or_empty_classes_are_rejected(): void
    {
        DB::table('school_classes')->where('id', $this->classId)->update(['is_active' => false]);
        $this->postJson($this->storeUrl(), $this->data())->assertUnprocessable()->assertJsonValidationErrors('class_ids');
        DB::table('school_classes')->where('id', $this->classId)->update(['is_active' => true]);
        DB::table('users')->where('id', $this->student->id)->update(['is_active' => false]);
        $this->postJson($this->storeUrl(), $this->data())->assertUnprocessable()->assertJsonValidationErrors('class_ids');
    }
    public function test_only_active_same_school_teachers_can_supervise(): void
    {
        $foreign = School::factory()->create();
        $teacher = User::factory()->for($foreign)->teacher()->create();
        foreach ([$this->admin->id, $this->student->id, $teacher->id] as $id)
            $this->postJson($this->storeUrl(), $this->data(['supervisor_ids' => [$id]]))->assertUnprocessable()->assertJsonValidationErrors('supervisor_ids');
        DB::table('users')->where('id', $this->teacher->id)->update(['is_active' => false]);
        $this->postJson($this->storeUrl(), $this->data())->assertUnprocessable()->assertJsonValidationErrors('supervisor_ids');
    }
    public function test_overlapping_participant_schedules_are_rejected(): void
    {
        $this->save();
        $other = $this->package();
        $teacher = User::factory()->for($this->school)->teacher()->create();
        $this->postJson($this->storeUrl(), $this->data(['code' => 'S2', 'version_refs' => [$this->versionRef($other)], 'supervisor_ids' => [$teacher->id]]))->assertUnprocessable()->assertJsonValidationErrors('starts_at');
    }
    public function test_overlapping_supervisors_and_adjacent_windows(): void
    {
        $this->save();
        $b = $this->classB();
        $this->studentIn($b);
        $other = $this->package($b);
        $extra = ['code' => 'S2', 'class_ids' => [$b], 'version_refs' => [$this->versionRef($other)]];
        $this->postJson($this->storeUrl(), $this->data($extra))->assertUnprocessable()->assertJsonValidationErrors('supervisor_ids');
        $this->save($extra + ['starts_at' => '2026-12-02T10:00', 'ends_at' => '2026-12-02T12:00']);
        $this->assertDatabaseCount('exam_sessions', 2);
    }
    public function test_same_student_cannot_repeat_package_across_sessions(): void
    {
        $this->save();
        $this->postJson($this->storeUrl(), $this->data(['code' => 'S2', 'starts_at' => '2026-12-03T08:00', 'ends_at' => '2026-12-03T10:00']))->assertUnprocessable()->assertJsonValidationErrors('version_refs');
    }
    public function test_session_update_refreshes_roster_and_revision(): void
    {
        $s = $this->save();
        $new = $this->studentIn($this->classId);
        $this->patch($this->updateUrl($s), $this->updateData($s, ['name' => 'Sesi baru']))->assertRedirect()->assertSessionHasNoErrors();
        $s = $s->fresh();
        $this->assertSame(1, $s->revision);
        $this->assertSame('Sesi baru', $s->name);
        $this->assertTrue($s->participants()->where('student_id', $new->id)->exists());
        $this->assertSame(2, $s->participants()->count());
    }
    public function test_stale_session_revision_and_protected_fields_are_rejected(): void
    {
        $s = $this->save();
        $this->patchJson($this->updateUrl($s), $this->updateData($s, ['revision' => 99]))->assertStatus(409);
        $this->patchJson($this->updateUrl($s), $this->updateData($s, ['status' => 'scheduled', 'school_id' => 999, 'token_hash' => 'x']))->assertUnprocessable()->assertJsonValidationErrors(['status', 'school_id', 'token_hash']);
        $this->assertSame(0, $s->fresh()->revision);
    }
    public function test_package_revision_change_requires_explicit_reselection(): void
    {
        $s = $this->save();
        $old = $this->versionRef($this->package);
        $this->exams->updatePackage($this->admin, $this->package->id, $this->ref($this->package) + ['title' => 'Paket diubah', 'description' => null]);
        $this->patchJson($this->updateUrl($s), $this->updateData($s, ['version_refs' => [$old]]))->assertStatus(409);
        $this->postJson(route('admin.exam-sessions.token', $s->id), ['revision' => $s->revision])->assertStatus(409);
        $this->patch($this->updateUrl($s), $this->updateData($s))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($this->ref($this->package)['draft_revision'], $s->fresh()->exams()->firstOrFail()->planned_revision);
    }
    public function test_token_is_hashed_window_bounded_rotated_and_not_serialized(): void
    {
        $s = $this->save(['token_ttl_minutes' => 120]);
        $response = $this->post(route('admin.exam-sessions.token', $s->id), ['revision' => 0])->assertOk();
        $token = $response->viewData('token');
        $s = $s->fresh();
        $this->assertMatchesRegularExpression('/^[A-F0-9]{12}$/', $token);
        $this->assertTrue(Hash::check($token, $s->token_hash));
        $this->assertArrayNotHasKey('token_hash', $s->toArray());
        $this->assertTrue($s->token_valid_from->equalTo($s->starts_at));
        $this->assertTrue($s->token_expires_at->equalTo($s->ends_at));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->get(route('admin.exam-sessions.edit', $s->id))->assertOk()->assertDontSee($token)->assertDontSee($s->token_hash);
        $result = $this->sessions->issueToken($this->admin, $s->id, ['revision' => $s->revision]);
        $this->assertFalse(Hash::check($token, $result['session']->token_hash));
        $this->assertTrue(Hash::check($result['token'], $result['session']->token_hash));
    }
    public function test_update_invalidates_token_and_expired_session_cannot_issue(): void
    {
        $s = $this->save();
        $this->sessions->issueToken($this->admin, $s->id, ['revision' => 0]);
        $s = $s->fresh();
        $this->patch($this->updateUrl($s), $this->updateData($s))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNull($s->fresh()->token_hash);
        $this->travelTo(Carbon::parse('2026-12-02 04:00:00', 'UTC'));
        $this->postJson(route('admin.exam-sessions.token', $s->id), ['revision' => $s->fresh()->revision])->assertUnprocessable()->assertJsonValidationErrors('token');
    }
    public function test_cancel_releases_conflicts_and_keeps_history(): void
    {
        $s = $this->save();
        $this->sessions->issueToken($this->admin, $s->id, ['revision' => 0]);
        $s = $s->fresh();
        $this->patch(route('admin.exam-sessions.cancel', $s->id), ['revision' => $s->revision, 'confirm' => '1'])->assertRedirect()->assertSessionHasNoErrors();
        $s = $s->fresh();
        $this->assertSame('cancelled', $s->status);
        $this->assertNull($s->token_hash);
        $this->assertSame(1, $s->exams()->count());
        $this->patchJson($this->updateUrl($s), $this->updateData($s))->assertStatus(409);
        $this->save(['code' => 'S2']);
        $this->assertDatabaseCount('exam_sessions', 2);
    }
    public function test_cross_school_and_non_admin_access_are_denied(): void
    {
        $s = $this->save();
        $foreign = School::factory()->create();
        $admin = User::factory()->for($foreign)->admin()->create();
        config(['cbt.school_code' => $foreign->code]);
        $this->actingAs($admin)->get(route('admin.exam-sessions.edit', $s->id))->assertNotFound();
        $this->patchJson($this->updateUrl($s), $this->updateData($s))->assertNotFound();
        config(['cbt.school_code' => $this->school->code]);
        foreach ([$this->teacher, $this->student] as $user) {
            $this->actingAs($user)->getJson(route('admin.exam-sessions.index'))->assertForbidden();
            $this->postJson($this->storeUrl(), $this->data())->assertForbidden();
        }
    }
    public function test_failed_replacement_rolls_back_session_and_child_rows(): void
    {
        $s = $this->save();
        $before = $s->getRawOriginal();
        $participants = $s->participants()->pluck('student_id')->all();
        $this->studentIn($this->classId);
        $triggered = false;
        DB::listen(function (QueryExecuted $query) use (&$triggered) {
            if (!$triggered && str_contains(strtolower($query->sql), 'insert into') && str_contains($query->sql, 'exam_session_participants')) {
                $triggered = true;
                throw new \RuntimeException('Injected insert failure');
            }
        });
        try {
            $this->sessions->save($this->admin, $s->id, $this->updateData($s, ['name' => 'Fail']));
            $this->fail('Expected failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Injected insert failure', $e->getMessage());
        }
        $this->assertTrue($triggered);
        $this->assertSame($before, $s->fresh()->getRawOriginal());
        $this->assertEquals($participants, $s->participants()->pluck('student_id')->all());
    }
    public function test_composite_foreign_key_rejects_foreign_school_participant(): void
    {
        $s = $this->save();
        $foreign = School::factory()->create();
        $student = User::factory()->for($foreign)->student()->create();
        $this->expectException(QueryException::class);
        DB::table('exam_session_participants')->insert(['school_id' => $this->school->id, 'exam_session_id' => $s->id, 'student_id' => $student->id, 'school_class_id' => $this->classId]);
    }
}
