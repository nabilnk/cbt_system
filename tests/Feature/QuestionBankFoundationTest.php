<?php

namespace Tests\Feature;

use App\Enums\QuestionType;
use App\Enums\QuestionVersionStatus;
use App\Models\AcademicYear;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\QuestionStimulus;
use App\Models\QuestionVersion;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use App\Services\Questions\QuestionBankService;
use App\Services\Teachers\TeacherAssignmentService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QuestionBankFoundationTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $admin;
    private User $teacher;

    private AcademicYear $year;
    private Semester $semester;
    private SchoolClass $class;

    private Subject $math;
    private Subject $informatics;

    private QuestionBankService $bank;
    private AcademicCalendarService $calendar;
    private MasterCatalogService $catalog;
    private TeacherAssignmentService $assignments;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->bind(
            \App\Http\Middleware\RequireQuestionRevision::class,
            \Tests\Support\LegacyQuestionRevisionMiddleware::class
        );

        $this->withoutVite();

        $this->school = School::factory()->create();

        $this->admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        $this->teacher = User::factory()
            ->for($this->school)
            ->teacher()
            ->create();

        config([
            'cbt.school_code' => $this->school->code,
        ]);

        $this->bank = app(QuestionBankService::class);

        $this->calendar = app(
            AcademicCalendarService::class
        );

        $this->catalog = app(
            MasterCatalogService::class
        );

        $this->assignments = app(
            TeacherAssignmentService::class
        );

        $this->year = $this->calendar->saveYear(
            $this->school,
            [
                'starts_on' => '2026-07-01',
                'ends_on' => '2027-06-30',
            ]
        );

        $this->semester = $this->calendar->saveSemester(
            $this->school,
            $this->year->id,
            [
                'number' => 1,
                'starts_on' => '2026-07-01',
                'ends_on' => '2026-12-31',
            ]
        );

        $this->calendar->activateYear(
            $this->school,
            $this->year->id
        );

        $this->calendar->activateSemester(
            $this->school,
            $this->year->id,
            $this->semester->id
        );

        $this->math = $this->makeSubject(
            $this->school,
            'MTK',
            'Matematika'
        );

        $this->informatics = $this->makeSubject(
            $this->school,
            'INF',
            'Informatika'
        );

        $this->class = $this->catalog->saveSchoolClass(
            $this->school,
            [
                'academic_year_id' => $this->year->id,
                'grade' => 10,
                'name' => 'A',
                'is_active' => true,
            ]
        );

        $this->assignTeacher($this->teacher);
    }

    private function makeSubject(
        School $school,
        string $code,
        string $name
    ): Subject {
        return $this->catalog->saveSubject(
            $school,
            [
                'code' => $code,
                'name' => $name,
                'is_active' => true,
            ]
        );
    }

    private function assignTeacher(User $teacher): void
    {
        $this->assignments->create(
            $this->school,
            $teacher->id,
            [
                'subject_id' => $this->math->id,
                'semester_id' => $this->semester->id,
                'school_class_id' => $this->class->id,
            ]
        );
    }

    private function data(array $extra = []): array
    {
        return array_merge([
            'subject_id' => $this->math->id,
            'type' => 'single_choice',
            'title' => 'Persamaan Linear Testing',
            'competency' => 'Aljabar',
        ], $extra);
    }

    private function draft(
        ?User $actor = null,
        array $extra = []
    ): Question {
        return $this->bank->createDraft(
            $actor ?? $this->admin,
            $this->data($extra)
        );
    }

    /*
     * Test-only fixture helper.
     * This is not the production version publication workflow.
     */
    private function insertVersion(
        Question $question,
        array $extra = []
    ): int {
        return DB::table('question_versions')
            ->insertGetId(array_merge([
                'school_id' => $question->school_id,
                'subject_id' => $question->subject_id,
                'question_id' => $question->id,
                'created_by' => $question->created_by,
                'version_number' => 2,
                'status' => 'draft',
                'title' => 'Versi Testing Berikutnya',
                'created_at' => now(),
                'updated_at' => now(),
            ], $extra));
    }

    private function stimulus(
        Subject $subject
    ): QuestionStimulus {
        $stimulus = new QuestionStimulus();

        $stimulus->school_id = $subject->school_id;
        $stimulus->subject_id = $subject->id;
        $stimulus->created_by = $this->admin->id;
        $stimulus->title = 'Stimulus Testing';
        $stimulus->content = 'Materi pendukung soal testing.';

        $stimulus->save();

        return $stimulus;
    }

    // 01
    public function test_admin_and_teacher_can_open_question_bank_pages(): void
    {
        foreach ([
            [$this->admin, 'admin.questions'],
            [$this->teacher, 'teacher.questions'],
        ] as [$actor, $prefix]) {

            $this->actingAs($actor)
                ->get(route($prefix . '.index'))
                ->assertOk()
                ->assertSee('Bank Soal');

            $this->get(route($prefix . '.create'))
                ->assertOk()
                ->assertSee('Judul Internal')
                ->assertSee('Jenis Soal');
        }
    }

    // 02
    public function test_admin_can_create_drafts_for_all_six_question_types(): void
    {
        $this->actingAs($this->admin);

        foreach (QuestionType::cases() as $type) {

            $response = $this->post(
                route('admin.questions.store'),
                $this->data([
                    'type' => $type->value,
                    'title' => 'Soal ' . $type->value,
                ])
            )->assertSessionHasNoErrors();

            $question = $this->school->questions()
                ->where('type', $type->value)
                ->firstOrFail();

            $response->assertRedirect(
                route('admin.questions.edit', $question->id)
            );

            $version = $question->latestVersion;

            $this->assertSame($type, $question->type);

            $this->assertEquals(
                $this->admin->id,
                $question->created_by
            );

            $this->assertSame(
                1,
                $version->version_number
            );

            $this->assertSame(
                QuestionVersionStatus::Draft,
                $version->status
            );

            $this->assertNull($version->prompt);
            $this->assertNull($version->scoring_config);
            $this->assertNull($version->published_at);
        }

        $this->assertDatabaseCount('questions', 6);
        $this->assertDatabaseCount('question_versions', 6);
        $this->assertDatabaseCount('question_options', 0);
    }

    // 03
    public function test_admin_can_update_draft_metadata_without_creating_new_version(): void
    {
        $question = $this->draft();

        $originalVersion = $question->latestVersion;

        $this->actingAs($this->admin)
            ->get(route('admin.questions.edit', $question->id))
            ->assertOk()
            ->assertSee('Persamaan Linear Testing');

        $this->patch(
            route('admin.questions.update', $question->id),
            [
                'title' => 'Metadata Diperbarui',
                'competency' => 'Persamaan Kuadrat',
            ]
        )->assertSessionHasNoErrors();

        $updated = $originalVersion->fresh();

        $this->assertSame(
            'Metadata Diperbarui',
            $updated->title
        );

        $this->assertSame(
            'Persamaan Kuadrat',
            $updated->competency
        );

        $this->assertSame(1, $updated->version_number);

        $this->assertSame(
            1,
            $question->versions()->count()
        );
    }

    // 04
    public function test_invalid_and_protected_question_fields_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post(
                route('admin.questions.store'),
                $this->data([
                    'type' => 'invalid_type',
                    'title' => '',
                    'school_id' => 999,
                    'status' => 'published',
                    'scoring_config' => ['correct' => 'A'],
                ])
            )
            ->assertSessionHasErrors([
                'type',
                'title',
                'school_id',
                'status',
                'scoring_config',
            ]);

        $this->assertDatabaseCount('questions', 0);

        $question = $this->draft();

        $this->patch(
            route('admin.questions.update', $question->id),
            [
                'title' => 'Invalid Update',
                'subject_id' => $this->informatics->id,
                'type' => 'essay',
                'created_by' => $this->teacher->id,
                'version_number' => 99,
                'published_at' => now()->toDateTimeString(),
            ]
        )->assertSessionHasErrors([
                    'subject_id',
                    'type',
                    'created_by',
                    'version_number',
                    'published_at',
                ]);

        $this->assertSame(
            QuestionType::SingleChoice,
            $question->fresh()->type
        );

        $this->assertEquals(
            $this->math->id,
            $question->fresh()->subject_id
        );
    }

    // 05
    public function test_inactive_and_foreign_subjects_cannot_be_used_for_new_drafts(): void
    {
        $otherSchool = School::factory()->create();

        $foreign = $this->makeSubject(
            $otherSchool,
            'MTK',
            'Matematika Sekolah Lain'
        );

        $this->informatics->update([
            'is_active' => false,
        ]);

        $this->actingAs($this->admin);

        foreach ([$foreign, $this->informatics] as $subject) {

            $this->post(
                route('admin.questions.store'),
                $this->data([
                    'subject_id' => $subject->id,
                ])
            )->assertSessionHasErrors('subject_id');
        }

        $this->assertDatabaseCount('questions', 0);
        $this->assertDatabaseCount('question_versions', 0);
    }

    // 06
    public function test_teacher_can_create_questions_only_for_effective_assigned_subjects(): void
    {
        $this->actingAs($this->teacher)
            ->get(route('teacher.questions.create'))
            ->assertOk()
            ->assertViewHas(
                'subjects',
                fn($subjects) =>
                    $subjects->count() === 1
                    && $subjects->first()->id === $this->math->id
            );

        $this->post(
            route('teacher.questions.store'),
            $this->data()
        )->assertSessionHasNoErrors();

        $question = $this->teacher->createdQuestions()
            ->firstOrFail();

        $this->assertEquals(
            $this->teacher->id,
            $question->created_by
        );

        $this->post(
            route('teacher.questions.store'),
            $this->data([
                'subject_id' => $this->informatics->id,
            ])
        )->assertSessionHasErrors('subject_id');

        $this->assertDatabaseCount('questions', 1);
    }

    // 07
    public function test_teacher_without_assignments_cannot_create_questions(): void
    {
        $unassigned = User::factory()
            ->for($this->school)
            ->teacher()
            ->create();

        $this->actingAs($unassigned)
            ->get(route('teacher.questions.create'))
            ->assertOk()
            ->assertSee(
                'Tidak ada mata pelajaran yang dapat digunakan'
            );

        $this->post(
            route('teacher.questions.store'),
            $this->data()
        )->assertSessionHasErrors('subject_id');

        $this->assertDatabaseCount('questions', 0);
    }

    // 08
    public function test_teacher_can_only_view_and_edit_own_questions(): void
    {
        $anotherTeacher = User::factory()
            ->for($this->school)
            ->teacher()
            ->create();

        $this->assignTeacher($anotherTeacher);

        $own = $this->draft(
            $this->teacher,
            ['title' => 'Soal Guru Sendiri']
        );

        $other = $this->draft(
            $anotherTeacher,
            ['title' => 'Soal Guru Lain']
        );

        $adminQuestion = $this->draft(
            $this->admin,
            ['title' => 'Soal Admin Rahasia']
        );

        $this->actingAs($this->teacher)
            ->get(route('teacher.questions.index'))
            ->assertOk()
            ->assertViewHas(
                'records',
                fn($records) =>
                    $records->total() === 1
                    && $records->items()[0]->id === $own->id
            )
            ->assertSee('Soal Guru Sendiri')
            ->assertDontSee('Soal Guru Lain')
            ->assertDontSee('Soal Admin Rahasia');

        $this->patch(
            route('teacher.questions.update', $own->id),
            ['title' => 'Soal Sendiri Diperbarui']
        )->assertSessionHasNoErrors();

        foreach ([$other, $adminQuestion] as $question) {

            $this->get(
                route('teacher.questions.edit', $question->id)
            )->assertNotFound();

            $this->patch(
                route('teacher.questions.update', $question->id),
                ['title' => 'Unauthorized']
            )->assertNotFound();
        }
    }

    // 09
    public function test_revoking_assignment_removes_teacher_access_but_preserves_questions(): void
    {
        $question = $this->draft($this->teacher);

        $assignment = $this->teacher
            ->teachingAssignments()
            ->firstOrFail();

        $this->assignments->setStatus(
            $this->school,
            $this->teacher->id,
            $assignment->id,
            false
        );

        $this->actingAs($this->teacher)
            ->get(route('teacher.questions.index'))
            ->assertOk()
            ->assertViewHas(
                'records',
                fn($records) => $records->total() === 0
            );

        $this->get(
            route('teacher.questions.edit', $question->id)
        )->assertNotFound();

        $this->patch(
            route('teacher.questions.update', $question->id),
            ['title' => 'Unauthorized']
        )->assertNotFound();

        $this->actingAs($this->admin)
            ->get(route('admin.questions.edit', $question->id))
            ->assertOk();

        $this->assertDatabaseCount('questions', 1);
    }

    // 10
    public function test_semester_switch_restricts_question_access_without_deleting_history(): void
    {
        $question = $this->draft($this->teacher);

        $nextSemester = $this->calendar->saveSemester(
            $this->school,
            $this->year->id,
            [
                'number' => 2,
                'starts_on' => '2027-01-01',
                'ends_on' => '2027-06-30',
            ]
        );

        $this->calendar->activateSemester(
            $this->school,
            $this->year->id,
            $nextSemester->id
        );

        $this->actingAs($this->teacher)
            ->get(route('teacher.questions.edit', $question->id))
            ->assertNotFound();

        $this->actingAs($this->admin)
            ->get(route('admin.questions.edit', $question->id))
            ->assertOk();

        $this->assertDatabaseCount('questions', 1);
        $this->assertDatabaseCount('question_versions', 1);
    }

    // 11
    public function test_admin_cannot_access_questions_from_another_school(): void
    {
        $otherSchool = School::factory()->create();

        $otherAdmin = User::factory()
            ->for($otherSchool)
            ->admin()
            ->create();

        $otherSubject = $this->makeSubject(
            $otherSchool,
            'MTK',
            'Matematika Sekolah Lain'
        );

        $foreign = $this->draft(
            $otherAdmin,
            [
                'subject_id' => $otherSubject->id,
                'title' => 'Soal Sekolah Lain',
            ]
        );

        $this->actingAs($this->admin)
            ->get(route('admin.questions.index'))
            ->assertOk()
            ->assertDontSee('Soal Sekolah Lain');

        $this->get(
            route('admin.questions.edit', $foreign->id)
        )->assertNotFound();

        $this->patch(
            route('admin.questions.update', $foreign->id),
            ['title' => 'Unauthorized']
        )->assertNotFound();

        $this->assertSame(
            'Soal Sekolah Lain',
            $foreign->fresh()->latestVersion->title
        );
    }

    // 12
    public function test_students_cannot_access_question_bank_routes(): void
    {
        $question = $this->draft();

        $student = User::factory()
            ->for($this->school)
            ->student()
            ->create();

        $this->actingAs($student);

        foreach ([
            'admin.questions',
            'teacher.questions',
        ] as $prefix) {

            $this->get(route($prefix . '.index'))
                ->assertForbidden();

            $this->get(route($prefix . '.create'))
                ->assertForbidden();

            $this->post(
                route($prefix . '.store'),
                $this->data()
            )->assertForbidden();

            $this->get(
                route($prefix . '.edit', $question->id)
            )->assertForbidden();

            $this->patch(
                route($prefix . '.update', $question->id),
                ['title' => 'Unauthorized']
            )->assertForbidden();
        }
    }

    // 13
    public function test_question_search_filters_and_pagination_work(): void
    {
        for ($i = 1; $i <= 12; $i++) {

            $this->draft(
                $this->admin,
                ['title' => 'Aljabar Testing ' . $i]
            );
        }

        $this->draft(
            $this->admin,
            [
                'title' => 'Aljabar Jenis Lain',
                'type' => 'essay',
            ]
        );

        $this->draft(
            $this->admin,
            [
                'title' => 'Aljabar Mapel Lain',
                'subject_id' => $this->informatics->id,
            ]
        );

        $filters = [
            'q' => 'Aljabar',
            'subject_id' => $this->math->id,
            'type' => 'single_choice',
        ];

        $this->actingAs($this->admin)
            ->get(route('admin.questions.index', $filters))
            ->assertOk()
            ->assertViewHas(
                'records',
                fn($records) =>
                    $records->total() === 12
                    && $records->count() === 10
            )
            ->assertDontSee('Aljabar Jenis Lain')
            ->assertDontSee('Aljabar Mapel Lain');

        $this->get(route(
            'admin.questions.index',
            array_merge($filters, ['page' => 2])
        ))
            ->assertOk()
            ->assertViewHas(
                'records',
                fn($records) =>
                    $records->currentPage() === 2
                    && $records->count() === 2
            );
    }

    // 14
    public function test_published_version_metadata_cannot_be_updated(): void
    {
        $question = $this->draft();

        $version = $question->latestVersion;

        // Test-only published fixture.
        DB::table('question_versions')
            ->where('id', $version->id)
            ->update([
                'status' => 'published',
                'published_at' => now(),
            ]);

        $this->actingAs($this->admin)
            ->get(route('admin.questions.edit', $question->id))
            ->assertOk()
            ->assertSee('Versi yang telah dipublikasikan')
            ->assertDontSee('Simpan Metadata');

        $this->patch(
            route('admin.questions.update', $question->id),
            ['title' => 'Invalid Published Update']
        )->assertSessionHasErrors('question');

        $this->assertSame(
            'Persamaan Linear Testing',
            $version->fresh()->title
        );
    }

    // 15
    public function test_latest_version_metadata_update_preserves_older_published_version(): void
    {
        $question = $this->draft();

        $oldVersion = $question->latestVersion;

        DB::table('question_versions')
            ->where('id', $oldVersion->id)
            ->update([
                'status' => 'published',
                'published_at' => now(),
            ]);

        $newVersionId = $this->insertVersion(
            $question,
            ['version_number' => 2]
        );

        $this->assertEquals(
            $newVersionId,
            $question->fresh()->latestVersion->id
        );

        $this->actingAs($this->admin)
            ->patch(
                route('admin.questions.update', $question->id),
                ['title' => 'Judul Draft V2']
            )
            ->assertSessionHasNoErrors();

        $this->assertSame(
            'Persamaan Linear Testing',
            $oldVersion->fresh()->title
        );

        $this->assertSame(
            'Judul Draft V2',
            QuestionVersion::findOrFail($newVersionId)->title
        );

        $this->assertDatabaseCount('question_versions', 2);
    }

    // 16
    public function test_database_rejects_question_with_foreign_school_creator(): void
    {
        $otherSchool = School::factory()->create();

        $foreignTeacher = User::factory()
            ->for($otherSchool)
            ->teacher()
            ->create();

        $this->expectException(QueryException::class);

        DB::table('questions')->insert([
            'school_id' => $this->school->id,
            'subject_id' => $this->math->id,
            'created_by' => $foreignTeacher->id,
            'type' => 'single_choice',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // 17
    public function test_database_rejects_version_with_mismatched_question_subject(): void
    {
        $question = $this->draft();

        $this->expectException(QueryException::class);

        $this->insertVersion(
            $question,
            ['subject_id' => $this->informatics->id]
        );
    }

    // 18
    public function test_database_rejects_stimulus_from_a_different_subject(): void
    {
        $question = $this->draft();

        $stimulus = $this->stimulus(
            $this->informatics
        );

        $this->expectException(QueryException::class);

        $this->insertVersion(
            $question,
            ['stimulus_id' => $stimulus->id]
        );
    }

    // 19
    public function test_database_rejects_option_from_a_different_school(): void
    {
        $question = $this->draft();

        $version = $question->latestVersion;

        $otherSchool = School::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('question_options')->insert([
            'school_id' => $otherSchool->id,
            'question_version_id' => $version->id,
            'option_key' => 'opt_a',
            'content' => 'Jawaban A',
            'position' => 1,
        ]);
    }

    // 20
    public function test_database_rejects_duplicate_version_numbers(): void
    {
        $question = $this->draft();

        $this->expectException(QueryException::class);

        $this->insertVersion(
            $question,
            ['version_number' => 1]
        );
    }

    // 21
    public function test_subject_with_existing_questions_cannot_be_deleted(): void
    {
        // Use a subject without teaching assignments
        // to isolate question bank deletion protection.
        $question = $this->draft(
            $this->admin,
            ['subject_id' => $this->informatics->id]
        );

        $this->informatics->update([
            'is_active' => false,
        ]);

        $this->actingAs($this->admin)
            ->delete(
                route(
                    'admin.subjects.destroy',
                    $this->informatics->id
                )
            )
            ->assertSessionHasErrors('subject');

        $this->assertDatabaseHas('subjects', [
            'id' => $this->informatics->id,
        ]);

        $this->assertDatabaseHas('questions', [
            'id' => $question->id,
        ]);
    }

    // 22
    public function test_database_rejects_duplicate_option_keys_within_version(): void
    {
        $question = $this->draft();

        $version = $question->latestVersion;

        $option = new QuestionOption();

        $option->school_id = $this->school->id;
        $option->question_version_id = $version->id;
        $option->option_key = 'opt_a';
        $option->content = 'Jawaban A';
        $option->position = 1;

        $option->save();

        $this->expectException(QueryException::class);

        DB::table('question_options')->insert([
            'school_id' => $this->school->id,
            'question_version_id' => $version->id,
            'option_key' => 'opt_a',
            'content' => 'Jawaban B',
            'position' => 2,
        ]);
    }

    // 23
    public function test_shared_stimulus_and_private_scoring_configuration_are_supported(): void
    {
        $firstQuestion = $this->draft();

        $secondQuestion = $this->draft(
            $this->admin,
            ['title' => 'Soal Stimulus Kedua']
        );

        $stimulus = $this->stimulus($this->math);

        $firstVersion = $firstQuestion->latestVersion;
        $secondVersion = $secondQuestion->latestVersion;

        // Synthetic fixtures for future editor integration.
        $firstVersion->stimulus_id = $stimulus->id;

        $firstVersion->scoring_config = [
            'schema_version' => 1,
            'correct_option_keys' => ['opt_a'],
        ];

        $firstVersion->response_config = [
            'schema_version' => 1,
        ];

        $firstVersion->save();

        $secondVersion->stimulus_id = $stimulus->id;
        $secondVersion->save();

        $this->assertSame(
            2,
            $stimulus->questionVersions()->count()
        );

        $this->assertEquals(
            $stimulus->id,
            $firstVersion->fresh()->stimulus->id
        );

        $freshVersion = $firstVersion->fresh();

        $this->assertSame(
            ['opt_a'],
            $freshVersion->scoring_config['correct_option_keys']
        );

        $serialized = $freshVersion->toArray();

        $this->assertArrayNotHasKey(
            'scoring_config',
            $serialized
        );

        $this->assertArrayNotHasKey(
            'response_config',
            $serialized
        );
    }
}