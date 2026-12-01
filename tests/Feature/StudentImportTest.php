<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use App\Services\Students\StudentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Tests\TestCase;

class StudentImportTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $admin;
    private SchoolClass $class;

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

        $this->withCookie(
            config('session.cookie'),
            \Illuminate\Support\Str::random(40)
        );

        $this->school->license()->create([
            'expires_on' => now()->addYear()->toDateString(),
            'student_limit' => 150,
        ]);

        $calendar = app(AcademicCalendarService::class);

        $year = $calendar->saveYear(
            $this->school,
            [
                'starts_on' => '2026-07-01',
                'ends_on' => '2027-06-30',
            ]
        );

        $calendar->activateYear(
            $this->school,
            $year->id
        );

        $this->class = app(MasterCatalogService::class)
            ->saveSchoolClass(
                $this->school,
                [
                    'academic_year_id' => $year->id,
                    'grade' => 10,
                    'name' => 'A',
                    'is_active' => true,
                ]
            );
    }

    private function rows(): array
    {
        return [
            ['0012345678', 'Siswa Import A', 'L', '10-A'],
            ['0012345679', 'Siswa Import B', 'P', '10-A'],
        ];
    }

    private function excel(
        array $rows,
        bool $numericNisn = false,
        bool $formula = false
    ): UploadedFile {
        $workbook = new Spreadsheet();

        $sheet = $workbook->getActiveSheet();

        $allRows = array_merge([
            ['nisn', 'nama', 'jenis_kelamin', 'kelas'],
        ], $rows);

        foreach ($allRows as $row => $values) {
            foreach ($values as $column => $value) {
                $sheet->setCellValueExplicit(
                    [$column + 1, $row + 1],
                    (string) $value,
                    DataType::TYPE_STRING
                );
            }
        }

        if ($numericNisn) {
            $sheet->setCellValueExplicit(
                'A2',
                12345678,
                DataType::TYPE_NUMERIC
            );
        }

        if ($formula) {
            $sheet->setCellValueExplicit(
                'B2',
                '=1+1',
                DataType::TYPE_FORMULA
            );
        }

        ob_start();

        try {
            (new XlsxWriter($workbook))
                ->setPreCalculateFormulas(false)
                ->save('php://output');

            $contents = (string) ob_get_contents();
        } finally {
            ob_end_clean();
            $workbook->disconnectWorksheets();
        }

        return UploadedFile::fake()->createWithContent(
            'students.xlsx',
            $contents
        );
    }

    private function readWorkbook(string $contents): array
    {
        $path = tempnam(sys_get_temp_dir(), 'cbt-test-');

        if ($path === false) {
            throw new \RuntimeException(
                'Temporary test file could not be created.'
            );
        }

        file_put_contents($path, $contents);

        try {
            $workbook = (new XlsxReader())->load($path);

            try {
                return $workbook->getSheet(0)->toArray(
                    null,
                    false,
                    false
                );
            } finally {
                $workbook->disconnectWorksheets();
            }
        } finally {
            unlink($path);
        }
    }

    private function preview(
        ?UploadedFile $file = null
    ): \Illuminate\Testing\TestResponse {
        return $this->post(
            route('admin.students.import.preview'),
            ['file' => $file ?? $this->excel($this->rows())]
        );
    }

    // 01
    public function test_admin_can_download_excel_template(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.students.import.template'))
            ->assertOk()
            ->assertHeader(
                'Content-Disposition',
                'attachment; filename="template-import-siswa.xlsx"'
            );

        $rows = $this->readWorkbook(
            $response->getContent()
        );

        $this->assertSame(
            ['nisn', 'nama', 'jenis_kelamin', 'kelas'],
            $rows[0]
        );
    }

    // 02
    public function test_valid_preview_and_commit_create_students_and_credentials_once(): void
    {
        $this->actingAs($this->admin);

        $preview = $this->preview()
            ->assertOk()
            ->assertViewHas('valid', true);

        $token = $preview->viewData('token');

        $this->assertNotEmpty($token);

        $this->assertSame(
            0,
            $this->school->students()->count()
        );

        $this->assertDatabaseCount('student_enrollments', 0);

        $response = $this->post(
            route('admin.students.import.commit'),
            ['token' => $token]
        )->assertOk();

        $rows = $this->readWorkbook(
            $response->getContent()
        );

        $this->assertSame(
            ['nisn', 'nama', 'kelas', 'password'],
            $rows[0]
        );

        $students = $this->school->students()
            ->orderBy('nisn')
            ->get();

        $this->assertCount(2, $students);

        foreach ($students as $index => $student) {
            $credential = $rows[$index + 1];

            $this->assertSame(
                $student->nisn,
                $credential[0]
            );

            $this->assertTrue(
                Hash::check(
                    $credential[3],
                    $student->password
                )
            );

            $this->assertNotSame(
                $credential[3],
                $student->password
            );
        }

        $this->assertNotSame(
            $rows[1][3],
            $rows[2][3]
        );

        $this->assertDatabaseCount('student_enrollments', 2);
        $this->assertDatabaseCount('student_imports', 1);

        $this->post(
            route('admin.students.import.commit'),
            ['token' => $token]
        )->assertSessionHasErrors('token');

        $this->assertSame(
            2,
            $this->school->students()->count()
        );
    }

    // 03
    public function test_preview_rejects_duplicate_nisn_and_unknown_classes(): void
    {
        $this->actingAs($this->admin);

        $response = $this->preview(
            $this->excel([
                ['0012345678', 'Siswa A', 'L', '10-A'],
                ['0012345678', 'Siswa B', 'P', '99-X'],
            ])
        )
            ->assertOk()
            ->assertViewHas('valid', false)
            ->assertSee('NISN duplikat')
            ->assertSee('Kelas tidak ditemukan');

        $this->assertNull(
            $response->viewData('token')
        );

        $this->assertDatabaseCount('student_enrollments', 0);
    }

    // 04
    public function test_numeric_nisn_and_formula_cells_are_rejected(): void
    {
        $this->actingAs($this->admin);

        $this->preview(
            $this->excel(
                $this->rows(),
                numericNisn: true
            )
        )
            ->assertOk()
            ->assertViewHas('valid', false)
            ->assertSee('Sel harus berupa teks');

        $this->preview(
            $this->excel(
                $this->rows(),
                formula: true
            )
        )
            ->assertOk()
            ->assertViewHas('valid', false)
            ->assertSee('Formula Excel tidak diperbolehkan');

        $this->assertSame(
            0,
            $this->school->students()->count()
        );
    }

    // 05
    public function test_preview_rejects_import_exceeding_license_quota(): void
    {
        $this->school->license()->update([
            'student_limit' => 1,
        ]);

        $this->actingAs($this->admin);

        $this->preview()
            ->assertOk()
            ->assertViewHas('valid', false)
            ->assertSee('Kuota siswa tidak mencukupi');
    }

    // 06
    public function test_commit_rechecks_quota_after_preview(): void
    {
        $this->actingAs($this->admin);

        $token = $this->preview()
            ->assertOk()
            ->assertViewHas('valid', true)
            ->viewData('token');

        $this->school->license()->update([
            'student_limit' => 1,
        ]);

        $this->post(
            route('admin.students.import.commit'),
            ['token' => $token]
        )
            ->assertRedirect(route('admin.students.import.index'))
            ->assertSessionHasErrors('quota');

        $this->assertSame(
            0,
            $this->school->students()->count()
        );

        $this->assertDatabaseCount('student_imports', 0);
    }

    // 07
    public function test_commit_rolls_back_all_rows_when_a_duplicate_appears(): void
    {
        $this->actingAs($this->admin);

        $token = $this->preview()
            ->assertOk()
            ->viewData('token');

        app(StudentService::class)->create(
            $this->school,
            [
                'nisn' => '0012345679',
                'name' => 'Existing Student',
                'gender' => 'P',
                'school_class_id' => $this->class->id,
                'password' => 'ExistingPassword123!',
                'is_active' => true,
            ]
        );

        $this->post(
            route('admin.students.import.commit'),
            ['token' => $token]
        )->assertSessionHasErrors('nisn');

        $this->assertSame(
            1,
            $this->school->students()->count()
        );

        $this->assertDatabaseMissing('users', [
            'school_id' => $this->school->id,
            'nisn' => '0012345678',
        ]);

        $this->assertDatabaseCount('student_enrollments', 1);
        $this->assertDatabaseCount('student_imports', 0);
    }

    // 08
    public function test_another_admin_cannot_commit_someone_elses_preview(): void
    {
        $this->actingAs($this->admin);

        $token = $this->preview()
            ->assertOk()
            ->viewData('token');

        $otherAdmin = User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        $this->actingAs($otherAdmin)
            ->post(
                route('admin.students.import.commit'),
                ['token' => $token]
            )
            ->assertForbidden();

        $this->assertDatabaseCount('student_imports', 0);
    }

    // 09
    public function test_commit_rejects_changed_academic_year(): void
    {
        $this->actingAs($this->admin);

        $token = $this->preview()
            ->assertOk()
            ->viewData('token');

        $calendar = app(AcademicCalendarService::class);

        $newYear = $calendar->saveYear(
            $this->school,
            [
                'starts_on' => '2027-07-01',
                'ends_on' => '2028-06-30',
            ]
        );

        $calendar->activateYear(
            $this->school,
            $newYear->id
        );

        $this->post(
            route('admin.students.import.commit'),
            ['token' => $token]
        )->assertSessionHasErrors('token');

        $this->assertDatabaseCount('student_enrollments', 0);
        $this->assertDatabaseCount('student_imports', 0);
    }
}