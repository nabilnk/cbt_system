<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\User;
use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use App\Services\Students\StudentImportService;
use App\Services\Students\StudentService;
use App\Services\Teachers\TeacherAssignmentService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MasterDataIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $admin;

    private AcademicYear $year;
    private Semester $semester;

    private Subject $subject;
    private SchoolClass $classA;
    private SchoolClass $classB;

    private AcademicCalendarService $calendar;
    private MasterCatalogService $catalog;
    private StudentService $students;
    private TeacherAssignmentService $assignments;

    private string $sessionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->school = School::factory()->create();

        $this->admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        config([
            'cbt.school_code' => $this->school->code,
        ]);

        $this->sessionId = Str::random(40);

        $this->withCookie(
            config('session.cookie'),
            $this->sessionId
        );

        $this->school->license()->create([
            'expires_on' => now()->addYear()->toDateString(),
            'student_limit' => 150,
        ]);

        $this->calendar = app(AcademicCalendarService::class);
        $this->catalog = app(MasterCatalogService::class);
        $this->students = app(StudentService::class);
        $this->assignments = app(TeacherAssignmentService::class);

        $this->year = $this->makeYear($this->school, 2026);

        $this->semester = $this->makeSemester(
            $this->year,
            1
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

        $this->subject = $this->catalog->saveSubject(
            $this->school,
            [
                'code' => 'MTK',
                'name' => 'Matematika',
                'is_active' => true,
            ]
        );

        $this->classA = $this->makeClass($this->year, 'A');

        $this->classB = $this->makeClass($this->year, 'B');
    }

    private function makeYear(
        School $school,
        int $start
    ): AcademicYear {
        return $this->calendar->saveYear(
            $school,
            [
                'starts_on' => $start.'-07-01',
                'ends_on' => ($start + 1).'-06-30',
            ]
        );
    }

    private function makeSemester(
        AcademicYear $year,
        int $number
    ): Semester {
        $start = (int) $year->starts_on->format('Y');

        $data = $number === 1
            ? [
                'number' => 1,
                'starts_on' => $start.'-07-01',
                'ends_on' => $start.'-12-31',
            ]
            : [
                'number' => 2,
                'starts_on' => ($start + 1).'-01-01',
                'ends_on' => ($start + 1).'-06-30',
            ];

        return $this->calendar->saveSemester(
            $year->school,
            $year->id,
            $data
        );
    }

    private function makeClass(
        AcademicYear $year,
        string $name
    ): SchoolClass {
        return $this->catalog->saveSchoolClass(
            $year->school,
            [
                'academic_year_id' => $year->id,
                'grade' => 10,
                'name' => $name,
                'is_active' => true,
            ]
        );
    }

    private function teacher(): User
    {
        return User::factory()
            ->for($this->school)
            ->teacher()
            ->create();
    }

    private function assign(
        User $teacher,
        SchoolClass $class,
        ?Semester $semester = null
    ): void {
        $this->assignments->create(
            $this->school,
            $teacher->id,
            [
                'subject_id' => $this->subject->id,
                'semester_id' =>
                    ($semester ?? $this->semester)->id,
                'school_class_id' => $class->id,
            ]
        );
    }

    private function studentData(array $extra = []): array
    {
        return array_merge([
            'nisn' => '0012345601',
            'name' => 'Siswa Integrasi',
            'gender' => 'L',
            'school_class_id' => $this->classA->id,
            'is_active' => '1',
            'password' => 'IntegrationTest123!',
            'password_confirmation' => 'IntegrationTest123!',
        ], $extra);
    }

    private function student(array $extra = []): User
    {
        return $this->students->create(
            $this->school,
            $this->studentData($extra)
        );
    }

    private function excel(
        array $rows,
        array $headers = [
            'nisn',
            'nama',
            'jenis_kelamin',
            'kelas',
        ],
        bool $extraSheet = false
    ): UploadedFile {
        $workbook = new Spreadsheet();
        $sheet = $workbook->getActiveSheet();

        foreach (
            array_merge([$headers], $rows)
            as $rowIndex => $values
        ) {
            foreach ($values as $columnIndex => $value) {
                $sheet->setCellValueExplicit(
                    [$columnIndex + 1, $rowIndex + 1],
                    $value,
                    is_int($value)
                        ? DataType::TYPE_NUMERIC
                        : DataType::TYPE_STRING
                );
            }
        }

        if ($extraSheet) {
            $workbook->createSheet();
        }

        ob_start();

        try {
            (new Xlsx($workbook))->save('php://output');

            $contents = (string) ob_get_contents();
        } finally {
            ob_end_clean();

            $workbook->disconnectWorksheets();
        }

        return UploadedFile::fake()->createWithContent(
            'integration.xlsx',
            $contents
        );
    }

    private function defaultRows(): array
    {
        return [
            ['0012345691', 'Siswa Excel A', 'L', '10-A'],
            ['0012345692', 'Siswa Excel B', 'P', '10-B'],
        ];
    }

    private function preview(
        ?UploadedFile $file = null
    ): TestResponse {
        return $this->post(
            route('admin.students.import.preview'),
            [
                'file' => $file
                    ?? $this->excel($this->defaultRows()),
            ]
        );
    }

    private function validToken(): string
    {
        $response = $this->preview()
            ->assertOk()
            ->assertViewHas('valid', true);

        $token = $response->viewData('token');

        $this->assertIsString($token);

        return $token;
    }

    private function commit(string $token): TestResponse
    {
        return $this->post(
            route('admin.students.import.commit'),
            ['token' => $token]
        );
    }

    // 01
    public function test_complete_master_data_workflow_across_three_roles(): void
    {
        $this->actingAs($this->admin);

        $this->post(
            route('admin.teachers.store'),
            [
                'name' => 'Guru Integrasi',
                'email' => 'guru.integrasi@example.com',
                'is_active' => '1',
                'password' => 'TeacherIntegration123!',
                'password_confirmation' => 'TeacherIntegration123!',
            ]
        )->assertSessionHasNoErrors();

        $teacher = $this->school->teachers()->firstOrFail();

        $this->post(
            route('admin.teachers.assignments.store', $teacher->id),
            [
                'subject_id' => $this->subject->id,
                'semester_id' => $this->semester->id,
                'school_class_id' => $this->classA->id,
            ]
        )->assertSessionHasNoErrors();

        $this->post(
            route('admin.students.store'),
            $this->studentData()
        )->assertSessionHasNoErrors();

        $student = $this->school->students()->firstOrFail();

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('studentSummary', [
                'total' => 1,
                'active' => 1,
            ])
            ->assertViewHas('teacherSummary', [
                'total' => 1,
                'active' => 1,
            ]);

        $this->actingAs($teacher)
            ->get(route('teacher.students.index'))
            ->assertOk()
            ->assertSee($student->name);

        $this->get(route('teacher.subjects.index'))
            ->assertOk()
            ->assertSee('Matematika');

        $this->actingAs($student)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('Sesi Ujian')
            ->assertDontSee('10-A');

        $this->assertDatabaseHas('student_enrollments', [
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'school_class_id' => $this->classA->id,
            'current_slot' => 1,
        ]);

        $this->get(route('admin.students.index'))
            ->assertForbidden();
    }

    // 02
    public function test_student_transfer_updates_teacher_roster_immediately(): void
    {
        $teacherA = $this->teacher();
        $teacherB = $this->teacher();

        $this->assign($teacherA, $this->classA);
        $this->assign($teacherB, $this->classB);

        $student = $this->student();

        $this->assertSame(
            1,
            $this->students->teacherRoster($teacherA)->count()
        );

        $this->assertSame(
            0,
            $this->students->teacherRoster($teacherB)->count()
        );

        $this->students->place(
            $this->school,
            $student->id,
            $this->classB->id
        );

        $this->assertSame(
            0,
            $this->students->teacherRoster($teacherA)->count()
        );

        $this->assertSame(
            1,
            $this->students->teacherRoster($teacherB)->count()
        );

        $this->assertSame(
            2,
            $student->enrollments()->count()
        );
    }

    // 03
    public function test_semester_switch_changes_teacher_access_without_changing_student_class(): void
    {
        $firstTeacher = $this->teacher();
        $secondTeacher = $this->teacher();

        $secondSemester = $this->makeSemester(
            $this->year,
            2
        );

        $this->assign($firstTeacher, $this->classA);

        $this->assign(
            $secondTeacher,
            $this->classA,
            $secondSemester
        );

        $student = $this->student();

        $this->assertSame(
            1,
            $this->students->teacherRoster($firstTeacher)->count()
        );

        $this->calendar->activateSemester(
            $this->school,
            $this->year->id,
            $secondSemester->id
        );

        $this->assertSame(
            0,
            $this->students->teacherRoster($firstTeacher)->count()
        );

        $this->assertSame(
            1,
            $this->students->teacherRoster($secondTeacher)->count()
        );

        $this->assertSame(
            1,
            $student->enrollments()->count()
        );

        $this->assertEquals(
            $this->classA->id,
            $this->students->currentEnrollment($student)
                ->school_class_id
        );
    }

    // 04
    public function test_academic_year_switch_preserves_student_and_teacher_history(): void
    {
        $teacher = $this->teacher();

        $this->assign($teacher, $this->classA);

        $student = $this->student();

        $nextYear = $this->makeYear($this->school, 2027);
        $nextClass = $this->makeClass($nextYear, 'A');

        $nextSemester = $this->makeSemester($nextYear, 1);

        $this->assign(
            $teacher,
            $nextClass,
            $nextSemester
        );

        $this->calendar->activateYear(
            $this->school,
            $nextYear->id
        );

        $this->assertNull(
            $this->students->currentEnrollment($student)
        );

        $this->assertSame(
            0,
            $this->students->teacherRoster($teacher)->count()
        );

        $this->students->place(
            $this->school,
            $student->id,
            $nextClass->id
        );

        $this->calendar->activateSemester(
            $this->school,
            $nextYear->id,
            $nextSemester->id
        );

        $this->assertSame(
            1,
            $this->students->teacherRoster($teacher)->count()
        );

        $this->assertSame(
            2,
            $student->enrollments()->count()
        );

        $this->assertSame(
            2,
            $teacher->teachingAssignments()->count()
        );
    }

    // 05
    public function test_expired_license_blocks_new_accounts_but_preserves_existing_management(): void
    {
        $student = $this->student();

        $this->school->license()->update([
            'expires_on' => now()->subDays(2)->toDateString(),
        ]);

        $this->actingAs($this->admin)
            ->post(
                route('admin.students.store'),
                $this->studentData([
                    'nisn' => '0012345602',
                ])
            )
            ->assertSessionHasErrors('license');

        $this->patch(
            route('admin.students.update', $student->id),
            [
                'nisn' => $student->nisn,
                'name' => 'Nama Diperbarui',
                'gender' => 'L',
                'is_active' => '1',
            ]
        )->assertSessionHasNoErrors();

        $this->assertSame(
            'Nama Diperbarui',
            $student->fresh()->name
        );

        $this->assertSame(
            1,
            $this->school->students()->count()
        );

        $this->actingAs($student)
            ->get(route('student.dashboard'))
            ->assertOk();
    }

    // 06
    public function test_same_admin_cannot_commit_preview_from_different_session(): void
    {
        $this->actingAs($this->admin);

        $token = $this->validToken();

        $this->withCookie(
            config('session.cookie'),
            Str::random(40)
        );

        $this->commit($token)->assertForbidden();

        $this->assertSame(
            0,
            $this->school->students()->count()
        );

        $this->assertDatabaseCount('student_imports', 0);
    }

    // 07
    public function test_preview_expires_after_fifteen_minutes(): void
    {
        $this->actingAs($this->admin);

        $token = $this->validToken();

        $this->travel(16)->minutes();

        try {
            $this->commit($token)
                ->assertSessionHasErrors('token');

            $this->assertDatabaseCount('student_imports', 0);

            $this->assertSame(
                0,
                $this->school->students()->count()
            );
        } finally {
            $this->travelBack();
        }
    }

    // 08
    public function test_database_import_token_prevents_replay_even_if_cached_preview_remains(): void
    {
        $this->actingAs($this->admin);

        $token = $this->validToken();

        $cacheKey = 'cbt:student-import:'.$token;

        $encrypted = Cache::get($cacheKey);

        $this->assertIsString($encrypted);

        $this->commit($token)->assertOk();

        // Simulate a stale cache entry after a successful import.
        Cache::put(
            $cacheKey,
            $encrypted,
            now()->addMinutes(15)
        );

        $this->commit($token)
            ->assertSessionHasErrors('token');

        $this->assertDatabaseCount('student_imports', 1);

        $this->assertSame(
            2,
            $this->school->students()->count()
        );
    }

    // 09
    public function test_commit_rejects_class_changed_after_preview(): void
    {
        $this->actingAs($this->admin);

        $token = $this->validToken();

        $this->catalog->saveSchoolClass(
            $this->school,
            [
                'grade' => 10,
                'name' => 'B-BARU',
                'is_active' => true,
            ],
            $this->classB->id
        );

        $this->commit($token)
            ->assertSessionHasErrors('file');

        $this->assertSame(
            0,
            $this->school->students()->count()
        );

        $this->assertDatabaseCount('student_enrollments', 0);
        $this->assertDatabaseCount('student_imports', 0);
    }

    // 10
    public function test_license_expiration_after_preview_blocks_commit(): void
    {
        $this->actingAs($this->admin);

        $token = $this->validToken();

        $this->school->license()->update([
            'expires_on' => now()->subDays(2)->toDateString(),
        ]);

        $this->commit($token)
            ->assertSessionHasErrors('license');

        $this->assertDatabaseCount('student_imports', 0);

        $this->assertSame(
            0,
            $this->school->students()->count()
        );
    }

    // 11
    public function test_invalid_excel_headers_and_multiple_sheets_are_rejected(): void
    {
        $this->actingAs($this->admin);

        $this->preview(
            $this->excel(
                $this->defaultRows(),
                ['nisn_salah', 'nama', 'jenis_kelamin', 'kelas']
            )
        )->assertSessionHasErrors('file');

        $this->preview(
            $this->excel(
                $this->defaultRows(),
                extraSheet: true
            )
        )->assertSessionHasErrors('file');

        $this->assertSame(
            0,
            $this->school->students()->count()
        );
    }

    // 12
    public function test_invalid_nisn_and_oversized_cells_have_clear_preview_errors(): void
    {
        $this->actingAs($this->admin);

        $response = $this->preview(
            $this->excel([
                [12345678, 'Siswa Salah A', 'L', '10-A'],
                [12345679, 'Siswa Salah B', 'P', '10-B'],
            ])
        )
            ->assertOk()
            ->assertViewHas('valid', false)
            ->assertSee('Sel harus berupa teks')
            ->assertDontSee('NISN duplikat');

        $rows = $response->viewData('rows');

        $this->assertSame('12345678', $rows[0]['nisn']);

        $this->assertSame('12345679', $rows[1]['nisn']);

        $this->preview(
            $this->excel([
                [
                    '0012345691',
                    str_repeat('A', 1000),
                    'L',
                    '10-A',
                ],
            ])
        )
            ->assertOk()
            ->assertViewHas('valid', false)
            ->assertSee('Isi sel terlalu panjang');

        $this->assertSame(
            0,
            $this->school->students()->count()
        );
    }

    // 13
    public function test_database_rejects_enrollment_using_foreign_school_class(): void
    {
        $student = $this->student();

        $otherSchool = School::factory()->create();

        $otherYear = $this->makeYear($otherSchool, 2026);
        $otherClass = $this->makeClass($otherYear, 'A');

        $this->expectException(QueryException::class);

        DB::table('student_enrollments')->insert([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->year->id,
            'school_class_id' => $otherClass->id,
            'current_slot' => null,
            'started_at' => now(),
            'ended_at' => now(),
        ]);
    }

    // 14
    public function test_database_rejects_enrollment_using_class_from_wrong_year(): void
    {
        $student = $this->student();

        $nextYear = $this->makeYear($this->school, 2027);
        $nextClass = $this->makeClass($nextYear, 'A');

        $this->expectException(QueryException::class);

        DB::table('student_enrollments')->insert([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->year->id,
            'school_class_id' => $nextClass->id,
            'current_slot' => null,
            'started_at' => now(),
            'ended_at' => now(),
        ]);
    }

    // 15
    public function test_authenticated_portals_send_private_no_store_headers(): void
    {
        $teacher = $this->teacher();
        $student = $this->student();

        foreach ([
            [$this->admin, 'admin.students.index'],
            [$teacher, 'teacher.students.index'],
            [$student, 'student.dashboard'],
        ] as [$user, $route]) {

            $response = $this->actingAs($user)
                ->get(route($route))
                ->assertOk();

            $headers = $response->baseResponse->headers;

            $this->assertTrue(
                $headers->hasCacheControlDirective('no-store')
            );

            $this->assertTrue(
                $headers->hasCacheControlDirective('private')
            );
        }
    }

    // 16
    public function test_commit_rechecks_admin_status_inside_transaction(): void
    {
        $this->actingAs($this->admin);

        $token = $this->validToken();

        $this->school->users()
            ->where('id', $this->admin->id)
            ->update(['is_active' => false]);

        try {
            app(StudentImportService::class)->commit(
                $this->school,
                $this->admin,
                $this->sessionId,
                $token
            );

            $this->fail(
                'Import must reject a deactivated administrator.'
            );
        } catch (HttpException $exception) {
            $this->assertSame(
                403,
                $exception->getStatusCode()
            );

            $this->assertSame(
                'Administrator tidak lagi memiliki hak akses.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('student_imports', 0);

        $this->assertSame(
            0,
            $this->school->students()->count()
        );
    }
}
