<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use App\Services\Students\StudentService;
use App\Services\Teachers\TeacherAssignmentService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentManagementTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $admin;
    private AcademicYear $year;
    private SchoolClass $class;
    private StudentService $students;
    private AcademicCalendarService $calendar;
    private MasterCatalogService $catalog;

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

        $this->school->license()->create([
            'expires_on' => now()->addYear()->toDateString(),
            'student_limit' => 150,
        ]);

        $this->students = app(StudentService::class);

        $this->calendar = app(AcademicCalendarService::class);

        $this->catalog = app(MasterCatalogService::class);

        $this->year = $this->calendar->saveYear(
            $this->school,
            [
                'starts_on' => '2026-07-01',
                'ends_on' => '2027-06-30',
            ]
        );

        $this->calendar->activateYear(
            $this->school,
            $this->year->id
        );

        $this->class = $this->makeClass(
            $this->year,
            'A'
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

    public function test_independent_account_has_unique_number_and_uses_existing_login_guard(): void
    {
        $data = ['account_context'=>'independent','name'=>'Peserta QA','participant_number'=>'0001-A'];
        $this->actingAs($this->admin)->post(route('admin.students.store'), $data)
            ->assertOk()->assertViewIs('admin.students.credentials');
        $student = $this->school->students()->sole();
        $this->assertSame('0001-A', $student->participant_number);
        $this->assertNull($student->nisn);
        $this->assertDatabaseCount('student_enrollments', 0);
        $this->post(route('admin.students.store'), array_replace($data, ['participant_number'=>'0001-a']))
            ->assertSessionHasErrors('participant_number');
        $this->students->resetPassword($this->school, $student->id, 'test-only-password');
        auth()->logout();
        $this->post(route('student.login.store'), ['identity_type'=>'participant_number','participant_number'=>'0001-a','password'=>'test-only-password'])
            ->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($student);
    }

    private function data(array $extra = []): array
    {
        return array_merge([
            'nisn' => '0012345678',
            'name' => 'Siswa Testing',
            'gender' => 'L',
            'is_active' => '1',
            'school_class_id' => $this->class->id,
            'password' => 'StudentTest123!',
            'password_confirmation' => 'StudentTest123!',
        ], $extra);
    }

    private function createStudent(
        array $extra = []
    ): User {
        return $this->students->create(
            $this->school,
            $this->data($extra)
        );
    }

    private function identity(
        User $student,
        array $extra = []
    ): array {
        return array_merge([
            'nisn' => $student->nisn,
            'name' => $student->name,
            'gender' => $student->gender,
            'is_active' => (int) $student->is_active,
        ], $extra);
    }

    // 01
    public function test_admin_can_open_student_pages(): void
    {
        $student = $this->createStudent();

        $this->actingAs($this->admin)
            ->get(route('admin.students.index'))
            ->assertOk()
            ->assertSee('Siswa Testing');

        $this->get(route('admin.students.create'))
            ->assertOk()
            ->assertSee('NISN');

        $this->get(
            route('admin.students.edit', $student->id)
        )
            ->assertOk()
            ->assertSee('Riwayat Penempatan Kelas');
    }

    // 02
    public function test_student_creation_preserves_nisn_and_allows_login(): void
    {
        $this->actingAs($this->admin)
            ->post(
                route('admin.students.store'),
                $this->data()
            )
            ->assertSessionHasNoErrors();

        $student = $this->school->students()
            ->firstOrFail();

        $this->assertSame(
            '0012345678',
            $student->nisn
        );

        $this->assertTrue($student->isStudent());
        $this->assertNull($student->email);

        $this->assertTrue(
            Hash::check(
                'StudentTest123!',
                $student->password
            )
        );

        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $student->id,
            'school_class_id' => $this->class->id,
            'current_slot' => 1,
        ]);

        $this->post(route('logout'));

        $this->post(route('student.login.store'), [
            'nisn' => '0012345678',
            'password' => 'StudentTest123!',
        ])->assertRedirect(route('student.dashboard'));

        $this->assertAuthenticatedAs($student);
    }

    // 03
    public function test_nisn_uniqueness_is_scoped_to_school(): void
    {
        $otherSchool = School::factory()->create();

        User::factory()
            ->for($otherSchool)
            ->student()
            ->create(['nisn' => '0012345678']);

        $this->actingAs($this->admin)
            ->post(
                route('admin.students.store'),
                $this->data()
            )
            ->assertSessionHasNoErrors();

        $this->post(
            route('admin.students.store'),
            $this->data()
        )->assertSessionHasErrors('nisn');

        $this->assertSame(
            1,
            $this->school->students()->count()
        );
    }

    // 04
    public function test_invalid_and_protected_student_fields_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post(
                route('admin.students.store'),
                $this->data([
                    'nisn' => '12345',
                    'gender' => 'X',
                    'password' => 'short',
                    'password_confirmation' => 'wrong',
                    'role' => 'admin',
                    'email' => 'invalid@example.com',
                    'school_id' => 999,
                ])
            )
            ->assertSessionHasErrors([
                'nisn',
                'gender',
                'password',
                'role',
                'email',
                'school_id',
            ]);

        $this->assertSame(
            0,
            $this->school->students()->count()
        );
    }

    // 05
    public function test_student_update_and_deactivation_preserve_password_hash(): void
    {
        $student = $this->createStudent();

        $oldHash = $student->password;

        $this->actingAs($this->admin)
            ->patch(
                route('admin.students.update', $student->id),
                $this->identity($student, [
                    'name' => 'Nama Baru',
                    'is_active' => 0,
                ])
            )
            ->assertSessionHasNoErrors();

        $updated = $student->fresh();

        $this->assertSame('Nama Baru', $updated->name);
        $this->assertSame($oldHash, $updated->password);
        $this->assertFalse($updated->is_active);

        $this->post(route('logout'));

        $this->post(route('student.login.store'), [
            'nisn' => $student->nisn,
            'password' => 'StudentTest123!',
        ])->assertSessionHasErrors('auth');

        $this->assertGuest();
    }

    // 06
    public function test_password_reset_revokes_student_sessions(): void
    {
        $student = $this->createStudent();

        DB::table('sessions')->insert([
            'id' => 'student-session',
            'user_id' => $student->id,
            'payload' => '',
            'last_activity' => time(),
        ]);

        $this->actingAs($this->admin)
            ->patch(
                route('admin.students.password', $student->id),
                [
                    'password' => 'NewStudentPass123!',
                    'password_confirmation' => 'NewStudentPass123!',
                ]
            )
            ->assertSessionHasNoErrors();

        $this->assertTrue(
            Hash::check(
                'NewStudentPass123!',
                $student->fresh()->password
            )
        );

        $this->assertDatabaseMissing('sessions', [
            'id' => 'student-session',
        ]);
    }

    // 07
    public function test_unconfigured_and_expired_licenses_reject_new_students(): void
    {
        $this->school->license()->delete();

        $this->actingAs($this->admin)
            ->post(
                route('admin.students.store'),
                $this->data()
            )
            ->assertSessionHasErrors('license');

        $this->school->license()->create([
            'expires_on' => '2020-01-01',
            'student_limit' => 150,
        ]);

        $this->post(
            route('admin.students.store'),
            $this->data()
        )->assertSessionHasErrors('license');

        $this->assertDatabaseCount('student_enrollments', 0);
    }

    // 08
    public function test_inactive_students_still_consume_license_quota(): void
    {
        $this->school->license()->update([
            'student_limit' => 1,
        ]);

        $this->createStudent([
            'is_active' => 0,
        ]);

        $this->actingAs($this->admin)
            ->post(
                route('admin.students.store'),
                $this->data([
                    'nisn' => '0012345679',
                ])
            )
            ->assertSessionHasErrors('quota');

        $this->assertSame(
            1,
            $this->school->students()->count()
        );
    }

    // 09
    public function test_class_transfer_preserves_enrollment_history(): void
    {
        $student = $this->createStudent();

        $newClass = $this->makeClass($this->year, 'B');

        $this->actingAs($this->admin)
            ->post(
                route('admin.students.enrollment', $student->id),
                ['school_class_id' => $newClass->id]
            )
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('student_enrollments', [
            'student_id' => $student->id,
            'school_class_id' => $this->class->id,
            'current_slot' => null,
        ]);

        $old = $student->enrollments()
            ->where('school_class_id', $this->class->id)
            ->firstOrFail();

        $this->assertNotNull($old->ended_at);

        $this->assertEquals(
            $newClass->id,
            $this->students->currentEnrollment($student)
                ->school_class_id
        );

        $this->post(
            route('admin.students.enrollment', $student->id),
            ['school_class_id' => $newClass->id]
        )->assertSessionHasNoErrors();

        $this->assertDatabaseCount('student_enrollments', 2);
    }

    // 10
    public function test_new_academic_year_preserves_previous_enrollment(): void
    {
        $student = $this->createStudent();

        $newYear = $this->calendar->saveYear(
            $this->school,
            [
                'starts_on' => '2027-07-01',
                'ends_on' => '2028-06-30',
            ]
        );

        $this->calendar->activateYear(
            $this->school,
            $newYear->id
        );

        $newClass = $this->makeClass($newYear, 'A');

        $this->assertNull(
            $this->students->currentEnrollment($student)
        );

        $this->students->place(
            $this->school,
            $student->id,
            $newClass->id
        );

        $this->assertDatabaseCount('student_enrollments', 2);

        $this->assertEquals(
            $newYear->id,
            $this->students->currentEnrollment($student)
                ->academic_year_id
        );
    }

    // 11
    public function test_inactive_or_foreign_classes_are_rejected(): void
    {
        $this->class->update(['is_active' => false]);

        $this->actingAs($this->admin)
            ->post(
                route('admin.students.store'),
                $this->data()
            )
            ->assertSessionHasErrors('school_class_id');

        $otherSchool = School::factory()->create();

        $otherYear = $this->calendar->saveYear(
            $otherSchool,
            [
                'starts_on' => '2026-07-01',
                'ends_on' => '2027-06-30',
            ]
        );

        $this->calendar->activateYear(
            $otherSchool,
            $otherYear->id
        );

        $otherClass = $this->makeClass($otherYear, 'A');

        $this->post(
            route('admin.students.store'),
            $this->data([
                'school_class_id' => $otherClass->id,
            ])
        )->assertSessionHasErrors('school_class_id');

        $this->assertSame(
            0,
            $this->school->students()->count()
        );
    }

    // 12
    public function test_student_management_is_school_and_role_scoped(): void
    {
        $otherSchool = School::factory()->create();

        $foreignStudent = User::factory()
            ->for($otherSchool)
            ->student()
            ->create();

        $teacher = User::factory()
            ->for($this->school)
            ->teacher()
            ->create();

        $this->actingAs($this->admin)
            ->get(
                route('admin.students.edit', $foreignStudent->id)
            )
            ->assertNotFound();

        $this->patch(
            route('admin.students.password', $foreignStudent->id),
            [
                'password' => 'TestingPassword123!',
                'password_confirmation' => 'TestingPassword123!',
            ]
        )->assertNotFound();

        $this->get(
            route('admin.students.edit', $teacher->id)
        )->assertNotFound();

        $this->actingAs($teacher)
            ->post(
                route('admin.students.store'),
                $this->data()
            )
            ->assertForbidden();
    }

    // 13
    public function test_teacher_sees_only_students_in_effective_assigned_classes(): void
    {
        $visible = $this->createStudent();

        $secondClass = $this->makeClass($this->year, 'B');

        $this->createStudent([
            'nisn' => '0012345679',
            'name' => 'Siswa Kelas Lain',
            'school_class_id' => $secondClass->id,
        ]);

        $this->createStudent([
            'nisn' => '0012345680',
            'name' => 'Siswa Nonaktif',
            'is_active' => 0,
        ]);

        $teacher = User::factory()
            ->for($this->school)
            ->teacher()
            ->create();

        $semester = $this->calendar->saveSemester(
            $this->school,
            $this->year->id,
            [
                'number' => 1,
                'starts_on' => '2026-07-01',
                'ends_on' => '2026-12-31',
            ]
        );

        $this->calendar->activateSemester(
            $this->school,
            $this->year->id,
            $semester->id
        );

        $subject = $this->catalog->saveSubject(
            $this->school,
            [
                'code' => 'MTK',
                'name' => 'Matematika',
                'is_active' => true,
            ]
        );

        app(TeacherAssignmentService::class)->create(
            $this->school,
            $teacher->id,
            [
                'subject_id' => $subject->id,
                'semester_id' => $semester->id,
                'school_class_id' => $this->class->id,
            ]
        );

        $this->actingAs($teacher)
            ->get(route('teacher.students.index'))
            ->assertOk()
            ->assertSee($visible->name)
            ->assertDontSee('Siswa Kelas Lain')
            ->assertDontSee('Siswa Nonaktif');

        $this->get(route('admin.students.index'))
            ->assertForbidden();
    }

    // 14
    public function test_class_with_enrollment_history_cannot_be_deleted(): void
    {
        $this->createStudent();

        $this->class->update(['is_active' => false]);

        $this->actingAs($this->admin)
            ->delete(
                route('admin.school-classes.destroy', $this->class->id)
            )
            ->assertSessionHasErrors('school_class');

        $this->assertDatabaseHas('school_classes', [
            'id' => $this->class->id,
        ]);
    }

    // 15
    public function test_database_rejects_multiple_current_enrollments(): void
    {
        $student = $this->createStudent();

        $secondClass = $this->makeClass($this->year, 'B');

        $this->expectException(QueryException::class);

        DB::table('student_enrollments')->insert([
            'school_id' => $this->school->id,
            'student_id' => $student->id,
            'academic_year_id' => $this->year->id,
            'school_class_id' => $secondClass->id,
            'current_slot' => 1,
            'started_at' => now(),
        ]);
    }

    // 16
    public function test_staff_dashboard_displays_student_statistics_and_student_dashboard_lists_exams(): void
    {
        $student = $this->createStudent();

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('studentSummary', [
                'total' => 1,
                'active' => 1,
            ]);

        $this->actingAs($student)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('Sesi Ujian')
            ->assertDontSee('Kelas Saat Ini');
    }
}
