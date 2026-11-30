<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Semester;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use App\Services\Teachers\TeacherAssignmentService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class TeacherManagementTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $admin;
    private AcademicCalendarService $calendar;
    private MasterCatalogService $catalog;
    private TeacherAssignmentService $assignments;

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

        $this->calendar = app(AcademicCalendarService::class);
        $this->catalog = app(MasterCatalogService::class);

        $this->assignments = app(
            TeacherAssignmentService::class
        );
    }

    private function teacherData(array $extra = []): array
    {
        return array_merge([
            'name' => 'Guru Matematika',
            'email' => 'guru.mtk@example.com',
            'is_active' => '1',
            'password' => 'TeacherTest123!',
            'password_confirmation' => 'TeacherTest123!',
        ], $extra);
    }

    private function teacher(?School $school = null): User
    {
        return User::factory()
            ->for($school ?? $this->school)
            ->teacher()
            ->create();
    }

    private function year(
        int $start = 2026,
        ?School $school = null
    ): AcademicYear {
        return $this->calendar->saveYear(
            $school ?? $this->school,
            [
                'starts_on' => $start.'-07-01',
                'ends_on' => ($start + 1).'-06-30',
            ]
        );
    }

    private function semester(
        AcademicYear $year,
        int $number = 1
    ): Semester {
        $start = (int) $year->starts_on->format('Y');

        return $this->calendar->saveSemester(
            $year->school,
            $year->id,
            $number === 1
                ? [
                    'number' => 1,
                    'starts_on' => $start.'-07-01',
                    'ends_on' => $start.'-12-31',
                ]
                : [
                    'number' => 2,
                    'starts_on' => ($start + 1).'-01-01',
                    'ends_on' => ($start + 1).'-06-30',
                ]
        );
    }

    private function subject(
        string $code = 'MTK',
        string $name = 'Matematika',
        ?School $school = null
    ): Subject {
        return $this->catalog->saveSubject(
            $school ?? $this->school,
            [
                'code' => $code,
                'name' => $name,
                'is_active' => true,
            ]
        );
    }

    private function schoolClass(
        AcademicYear $year,
        string $name = 'A'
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

    private function fixture(
        ?School $school = null
    ): array {
        $school ??= $this->school;

        $year = $this->year(2026, $school);
        $semester = $this->semester($year);
        $subject = $this->subject('MTK', 'Matematika', $school);
        $class = $this->schoolClass($year);

        return [$year, $semester, $subject, $class];
    }

    private function assignmentData(
        Subject $subject,
        Semester $semester,
        SchoolClass $class
    ): array {
        return [
            'subject_id' => $subject->id,
            'semester_id' => $semester->id,
            'school_class_id' => $class->id,
        ];
    }

    private function assign(
        User $teacher,
        Subject $subject,
        Semester $semester,
        SchoolClass $class
    ): TeacherAssignment {
        return $this->assignments->create(
            $teacher->school,
            $teacher->id,
            $this->assignmentData($subject, $semester, $class)
        );
    }

    private function activatePeriod(
        AcademicYear $year,
        Semester $semester
    ): void {
        $this->calendar->activateYear(
            $year->school,
            $year->id
        );

        $this->calendar->activateSemester(
            $year->school,
            $year->id,
            $semester->id
        );
    }

    private function insertSession(
        User $user,
        string $id
    ): void {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'payload' => '',
            'last_activity' => time(),
        ]);
    }

    // 01
    public function test_admin_can_open_teacher_pages(): void
    {
        $teacher = $this->teacher();

        $this->actingAs($this->admin)
            ->get(route('admin.teachers.index'))
            ->assertOk()
            ->assertSee('User Guru')
            ->assertSee($teacher->name);

        $this->get(route('admin.teachers.create'))
            ->assertOk()
            ->assertSee('Tambah Guru');

        $this->get(route('admin.teachers.edit', $teacher->id))
            ->assertOk()
            ->assertSee('Reset Password Guru')
            ->assertSee('Riwayat Penugasan');
    }

    // 02
    public function test_admin_can_create_teacher_with_hashed_password(): void
    {
        $this->actingAs($this->admin)
            ->post(
                route('admin.teachers.store'),
                $this->teacherData([
                    'email' => 'GURU.MTK@EXAMPLE.COM',
                ])
            )
            ->assertSessionHasNoErrors();

        $teacher = $this->school->teachers()->firstOrFail();

        $this->assertSame(
            'guru.mtk@example.com',
            $teacher->email
        );

        $this->assertTrue($teacher->isTeacher());
        $this->assertNull($teacher->nisn);
        $this->assertTrue($teacher->is_active);

        $this->assertNotSame(
            'TeacherTest123!',
            $teacher->password
        );

        $this->assertTrue(
            Hash::check('TeacherTest123!', $teacher->password)
        );

        $this->post(route('logout'));

        $this->assertGuest();

        $this->post(route('staff.login.store'), [
            'email' => $teacher->email,
            'password' => 'TeacherTest123!',
        ])->assertRedirect(route('teacher.dashboard'));

        $this->assertAuthenticatedAs($teacher);
    }

    // 03
    public function test_admin_can_update_teacher_without_changing_password(): void
    {
        $teacher = $this->teacher();
        $oldHash = $teacher->password;

        $this->actingAs($this->admin)
            ->patch(
                route('admin.teachers.update', $teacher->id),
                [
                    'name' => 'Guru Matematika Baru',
                    'email' => 'guru.baru@example.com',
                    'is_active' => '1',
                ]
            )
            ->assertSessionHasNoErrors();

        $updated = $teacher->fresh();

        $this->assertSame(
            'Guru Matematika Baru',
            $updated->name
        );

        $this->assertSame(
            'guru.baru@example.com',
            $updated->email
        );

        $this->assertSame($oldHash, $updated->password);
        $this->assertTrue($updated->isTeacher());

        $this->assertEquals(
            $this->school->id,
            $updated->school_id
        );
    }

    // 04
    public function test_teacher_email_is_globally_unique(): void
    {
        $otherSchool = School::factory()->create();

        $other = $this->teacher($otherSchool);

        $this->actingAs($this->admin)
            ->post(
                route('admin.teachers.store'),
                $this->teacherData([
                    'email' => strtoupper($other->email),
                ])
            )
            ->assertSessionHasErrors('email');

        $this->post(
            route('admin.teachers.store'),
            $this->teacherData([
                'email' => $this->admin->email,
            ])
        )->assertSessionHasErrors('email');

        $this->assertSame(
            0,
            $this->school->teachers()->count()
        );
    }

    // 05
    public function test_invalid_credentials_and_protected_fields_are_rejected(): void
    {
        $otherSchool = School::factory()->create();

        $this->actingAs($this->admin)
            ->post(
                route('admin.teachers.store'),
                $this->teacherData([
                    'password' => 'short',
                    'password_confirmation' => 'different',
                    'role' => 'admin',
                    'school_id' => $otherSchool->id,
                    'nisn' => '1234567890',
                ])
            )
            ->assertSessionHasErrors([
                'password',
                'role',
                'school_id',
                'nisn',
            ]);

        $long = str_repeat('a', 73);

        $this->post(
            route('admin.teachers.store'),
            $this->teacherData([
                'password' => $long,
                'password_confirmation' => $long,
            ])
        )->assertSessionHasErrors('password');

        $teacher = $this->teacher();

        $this->patch(
            route('admin.teachers.update', $teacher->id),
            $this->teacherData([
                'email' => $teacher->email,
            ])
        )->assertSessionHasErrors('password');

        $this->assertSame(
            1,
            $this->school->teachers()->count()
        );
    }

    // 06
    public function test_password_reset_revokes_stored_sessions_and_remember_token(): void
    {
        $teacher = $this->teacher();

        $teacher->password = 'OldTeacherPass123!';
        $teacher->setRememberToken('old-remember-token');
        $teacher->save();

        $this->insertSession($teacher, 'teacher-session');
        $this->insertSession($this->admin, 'admin-session');

        $this->actingAs($this->admin)
            ->patch(
                route('admin.teachers.password', $teacher->id),
                [
                    'password' => 'NewTeacherPass123!',
                    'password_confirmation' => 'NewTeacherPass123!',
                ]
            )
            ->assertSessionHasNoErrors();

        $updated = $teacher->fresh();

        $this->assertFalse(
            Hash::check('OldTeacherPass123!', $updated->password)
        );

        $this->assertTrue(
            Hash::check('NewTeacherPass123!', $updated->password)
        );

        $this->assertNotSame(
            'old-remember-token',
            $updated->getRememberToken()
        );

        $this->assertDatabaseMissing('sessions', [
            'id' => 'teacher-session',
        ]);

        $this->assertDatabaseHas('sessions', [
            'id' => 'admin-session',
        ]);
    }

    // 07
    public function test_deactivated_teacher_cannot_login(): void
    {
        $teacher = $this->teacher();

        $teacher->password = 'TeacherTest123!';
        $teacher->save();

        $this->insertSession($teacher, 'inactive-session');

        $this->actingAs($this->admin)
            ->patch(
                route('admin.teachers.update', $teacher->id),
                [
                    'name' => $teacher->name,
                    'email' => $teacher->email,
                    'is_active' => '0',
                ]
            )
            ->assertSessionHasNoErrors();

        $this->assertFalse($teacher->fresh()->is_active);

        $this->assertDatabaseMissing('sessions', [
            'id' => 'inactive-session',
        ]);

        $this->post(route('logout'));

        $this->post(route('staff.login.store'), [
            'email' => $teacher->email,
            'password' => 'TeacherTest123!',
        ])->assertSessionHasErrors('auth');

        $this->assertGuest();
    }

    // 08
    public function test_teacher_management_rejects_other_schools_and_roles(): void
    {
        $otherSchool = School::factory()->create();

        $foreignTeacher = $this->teacher($otherSchool);

        $student = User::factory()
            ->for($this->school)
            ->student()
            ->create();

        $this->actingAs($this->admin);

        foreach ([$foreignTeacher, $student, $this->admin] as $user) {

            $this->get(
                route('admin.teachers.edit', $user->id)
            )->assertNotFound();

            $this->patch(
                route('admin.teachers.update', $user->id),
                [
                    'name' => 'Unauthorized',
                    'email' => 'unauthorized@example.com',
                    'is_active' => '1',
                ]
            )->assertNotFound();

            $this->patch(
                route('admin.teachers.password', $user->id),
                [
                    'password' => 'Unauthorized123!',
                    'password_confirmation' => 'Unauthorized123!',
                ]
            )->assertNotFound();
        }
    }

    // 09
    public function test_teacher_list_search_filter_and_pagination_are_scoped(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            User::factory()
                ->for($this->school)
                ->teacher()
                ->create([
                    'name' => 'Guru Matching '.$i,
                ]);
        }

        User::factory()
            ->for($this->school)
            ->teacher()
            ->inactive()
            ->create([
                'name' => 'Guru Matching Inactive',
            ]);

        $otherSchool = School::factory()->create();

        User::factory()
            ->for($otherSchool)
            ->teacher()
            ->create([
                'name' => 'Guru Matching Foreign',
            ]);

        $this->actingAs($this->admin)
            ->get(route('admin.teachers.index', [
                'q' => 'Matching',
                'status' => 'active',
            ]))
            ->assertOk()
            ->assertViewHas(
                'teachers',
                fn ($teachers) =>
                    $teachers->total() === 12
                    && $teachers->count() === 10
            )
            ->assertDontSee('Guru Matching Foreign');

        $this->get(route('admin.teachers.index', [
            'q' => 'Matching',
            'status' => 'active',
            'page' => 2,
        ]))
            ->assertOk()
            ->assertViewHas(
                'teachers',
                fn ($teachers) =>
                    $teachers->currentPage() === 2
                    && $teachers->count() === 2
            );
    }

    // 10
    public function test_admin_can_create_teacher_assignment(): void
    {
        [$year, $semester, $subject, $class] = $this->fixture();

        $teacher = $this->teacher();

        $this->actingAs($this->admin)
            ->post(
                route('admin.teachers.assignments.store', $teacher->id),
                $this->assignmentData($subject, $semester, $class)
            )
            ->assertRedirect(
                route('admin.teachers.edit', $teacher->id)
            )
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('teacher_assignments', [
            'school_id' => $this->school->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'academic_year_id' => $year->id,
            'semester_id' => $semester->id,
            'school_class_id' => $class->id,
            'is_active' => true,
        ]);

        $this->get(route('admin.teachers.edit', $teacher->id))
            ->assertOk()
            ->assertViewHas(
                'assignments',
                fn ($records) => $records->total() === 1
            )
            ->assertSee('Matematika')
            ->assertSee('10-A');
    }

    // 11
    public function test_duplicate_assignments_are_rejected_but_team_teaching_is_allowed(): void
    {
        [, $semester, $subject, $class] = $this->fixture();

        $first = $this->teacher();
        $second = $this->teacher();

        $this->assign($first, $subject, $semester, $class);

        $data = $this->assignmentData(
            $subject,
            $semester,
            $class
        );

        $this->actingAs($this->admin)
            ->post(
                route('admin.teachers.assignments.store', $first->id),
                $data
            )
            ->assertSessionHasErrors('assignment');

        $this->post(
            route('admin.teachers.assignments.store', $second->id),
            $data
        )->assertSessionHasNoErrors();

        $this->assertDatabaseCount('teacher_assignments', 2);
    }

    // 12
    public function test_assignment_rejects_cross_school_resources(): void
    {
        [, $semester, $subject, $class] = $this->fixture();

        $otherSchool = School::factory()->create();

        [
            ,
            $otherSemester,
            $otherSubject,
            $otherClass,
        ] = $this->fixture($otherSchool);

        $teacher = $this->teacher();

        $url = route(
            'admin.teachers.assignments.store',
            $teacher->id
        );

        $this->actingAs($this->admin);

        $this->post(
            $url,
            $this->assignmentData($otherSubject, $semester, $class)
        )->assertSessionHasErrors('subject_id');

        $this->post(
            $url,
            $this->assignmentData($subject, $otherSemester, $class)
        )->assertSessionHasErrors('semester_id');

        $this->post(
            $url,
            $this->assignmentData($subject, $semester, $otherClass)
        )->assertSessionHasErrors('school_class_id');

        $this->assertDatabaseCount('teacher_assignments', 0);
    }

    // 13
    public function test_assignment_rejects_class_from_different_academic_year(): void
    {
        [, $semester, $subject, ] = $this->fixture();

        $nextYear = $this->year(2027);
        $nextClass = $this->schoolClass($nextYear);
        $teacher = $this->teacher();

        $this->actingAs($this->admin)
            ->post(
                route('admin.teachers.assignments.store', $teacher->id),
                $this->assignmentData($subject, $semester, $nextClass)
            )
            ->assertSessionHasErrors('school_class_id');

        $this->assertDatabaseCount('teacher_assignments', 0);
    }

    // 14
    public function test_assignment_rejects_inactive_teachers_subjects_and_classes(): void
    {
        [, $semester, $subject, $class] = $this->fixture();

        $teacher = $this->teacher();

        $teacher->is_active = false;
        $teacher->save();

        $url = route(
            'admin.teachers.assignments.store',
            $teacher->id
        );

        $data = $this->assignmentData(
            $subject,
            $semester,
            $class
        );

        $this->actingAs($this->admin);

        $this->post($url, $data)
            ->assertSessionHasErrors('assignment');

        $teacher->is_active = true;
        $teacher->save();

        $subject->update(['is_active' => false]);

        $this->post($url, $data)
            ->assertSessionHasErrors('subject_id');

        $subject->update(['is_active' => true]);

        $class->update(['is_active' => false]);

        $this->post($url, $data)
            ->assertSessionHasErrors('school_class_id');

        $this->assertDatabaseCount('teacher_assignments', 0);
    }

    // 15
    public function test_assignment_status_changes_are_scoped_and_validated(): void
    {
        [, $semester, $subject, $class] = $this->fixture();

        $teacher = $this->teacher();
        $otherTeacher = $this->teacher();

        $assignment = $this->assign(
            $teacher,
            $subject,
            $semester,
            $class
        );

        $url = route('admin.teachers.assignments.status', [
            $teacher->id,
            $assignment->id,
        ]);

        $this->actingAs($this->admin);

        $this->patch(
            route('admin.teachers.assignments.status', [
                $otherTeacher->id,
                $assignment->id,
            ]),
            ['is_active' => '0']
        )->assertNotFound();

        $this->patch($url, ['is_active' => '0'])
            ->assertSessionHasNoErrors();

        $this->assertFalse($assignment->fresh()->is_active);

        $subject->update(['is_active' => false]);

        $this->patch($url, ['is_active' => '1'])
            ->assertSessionHasErrors('subject_id');

        $this->assertFalse($assignment->fresh()->is_active);

        $subject->update(['is_active' => true]);

        $this->patch($url, ['is_active' => '1'])
            ->assertSessionHasNoErrors();

        $this->assertTrue($assignment->fresh()->is_active);
    }

    // 16
    public function test_teacher_portal_only_displays_own_effective_assignments(): void
    {
        [$year, $semester, $subject, $class] = $this->fixture();

        $teacher = $this->teacher();
        $otherTeacher = $this->teacher();

        $otherSubject = $this->subject(
            'INF',
            'Informatika Rahasia'
        );

        $otherClass = $this->schoolClass($year, 'B');

        $expected = $this->assign(
            $teacher,
            $subject,
            $semester,
            $class
        );

        $this->assign(
            $otherTeacher,
            $otherSubject,
            $semester,
            $otherClass
        );

        $futureSemester = $this->semester($year, 2);

        $this->assign(
            $teacher,
            $otherSubject,
            $futureSemester,
            $otherClass
        );

        $this->activatePeriod($year, $semester);

        $this->actingAs($teacher);

        foreach ([
            'teacher.subjects.index',
            'teacher.school-classes.index',
        ] as $route) {

            $this->get(route($route))
                ->assertOk()
                ->assertViewHas(
                    'assignments',
                    fn ($records) =>
                        $records->total() === 1
                        && $records->items()[0]->id === $expected->id
                )
                ->assertDontSee('Informatika Rahasia')
                ->assertDontSee('10-B');
        }
    }

    // 17
    public function test_assignment_access_requires_exact_active_resource_combination(): void
    {
        [$year, $semester, $subject, $class] = $this->fixture();

        $teacher = $this->teacher();

        $otherSubject = $this->subject('INF', 'Informatika');
        $otherClass = $this->schoolClass($year, 'B');

        $first = $this->assign(
            $teacher,
            $subject,
            $semester,
            $class
        );

        $this->assign(
            $teacher,
            $otherSubject,
            $semester,
            $otherClass
        );

        $this->activatePeriod($year, $semester);

        $this->assertTrue(
            $this->assignments->allows(
                $teacher,
                $subject->id,
                $class->id,
                $semester->id
            )
        );

        $this->assertFalse(
            $this->assignments->allows(
                $teacher,
                $subject->id,
                $otherClass->id,
                $semester->id
            )
        );

        $subject->update(['is_active' => false]);

        $this->assertFalse(
            $this->assignments->allows(
                $teacher,
                $subject->id,
                $class->id,
                $semester->id
            )
        );

        $subject->update(['is_active' => true]);
        $class->update(['is_active' => false]);

        $this->assertFalse(
            $this->assignments->allows(
                $teacher,
                $subject->id,
                $class->id,
                $semester->id
            )
        );

        $class->update(['is_active' => true]);

        $this->assignments->setStatus(
            $this->school,
            $teacher->id,
            $first->id,
            false
        );

        $this->assertFalse(
            $this->assignments->allows(
                $teacher,
                $subject->id,
                $class->id,
                $semester->id
            )
        );
    }

    // 18
    public function test_semester_switch_changes_effective_assignments_without_deleting_history(): void
    {
        [$year, $firstSemester, $subject, $class] =
            $this->fixture();

        $secondSemester = $this->semester($year, 2);
        $teacher = $this->teacher();

        $first = $this->assign(
            $teacher,
            $subject,
            $firstSemester,
            $class
        );

        $second = $this->assign(
            $teacher,
            $subject,
            $secondSemester,
            $class
        );

        $this->activatePeriod($year, $firstSemester);

        $this->assertSame(
            $first->id,
            $this->assignments->effective($teacher)
                ->sole()
                ->id
        );

        $this->activatePeriod($year, $secondSemester);

        $this->assertSame(
            $second->id,
            $this->assignments->effective($teacher)
                ->sole()
                ->id
        );

        $this->assertDatabaseCount('teacher_assignments', 2);
        $this->assertTrue($first->fresh()->is_active);
    }

    // 19
    public function test_referenced_subject_class_and_semester_cannot_be_deleted(): void
    {
        [$year, $semester, $subject, $class] = $this->fixture();

        $teacher = $this->teacher();

        $assignment = $this->assign(
            $teacher,
            $subject,
            $semester,
            $class
        );

        $this->assignments->setStatus(
            $this->school,
            $teacher->id,
            $assignment->id,
            false
        );

        $subject->update(['is_active' => false]);
        $class->update(['is_active' => false]);

        $this->actingAs($this->admin);

        $this->delete(
            route('admin.subjects.destroy', $subject->id)
        )->assertSessionHasErrors('subject');

        $this->delete(
            route('admin.school-classes.destroy', $class->id)
        )->assertSessionHasErrors('school_class');

        $this->delete(
            route('admin.academic-years.semesters.destroy', [
                $year->id,
                $semester->id,
            ])
        )->assertSessionHasErrors('semester');

        $this->assertDatabaseHas('teacher_assignments', [
            'id' => $assignment->id,
        ]);

        $this->assertDatabaseHas('subjects', ['id' => $subject->id]);
        $this->assertDatabaseHas('school_classes', ['id' => $class->id]);
        $this->assertDatabaseHas('semesters', ['id' => $semester->id]);
    }

    // 20
    public function test_database_rejects_assignment_with_mismatched_year(): void
    {
        [$year, $semester, $subject, ] = $this->fixture();

        $otherYear = $this->year(2027);
        $otherClass = $this->schoolClass($otherYear);
        $teacher = $this->teacher();

        $this->expectException(QueryException::class);

        DB::table('teacher_assignments')->insert([
            'school_id' => $this->school->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'academic_year_id' => $year->id,
            'semester_id' => $semester->id,
            'school_class_id' => $otherClass->id,
            'is_active' => true,
        ]);
    }

    // 21
    public function test_non_admin_users_cannot_manage_teacher_accounts(): void
    {
        $teacher = $this->teacher();

        $student = User::factory()
            ->for($this->school)
            ->student()
            ->create();

        foreach ([$teacher, $student] as $user) {

            $this->actingAs($user)
                ->get(route('admin.teachers.index'))
                ->assertForbidden();

            $this->post(
                route('admin.teachers.store'),
                $this->teacherData()
            )->assertForbidden();

            $this->post(
                route('admin.teachers.assignments.store', $teacher->id),
                []
            )->assertForbidden();
        }

        $this->actingAs($student)
            ->get(route('teacher.subjects.index'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('teacher.school-classes.index'))
            ->assertForbidden();
    }

    // 22
    public function test_admin_and_teacher_dashboards_show_scoped_statistics(): void
    {
        [$year, $semester, $subject, $class] = $this->fixture();

        $teacher = $this->teacher();

        $inactive = $this->teacher();
        $inactive->is_active = false;
        $inactive->save();

        $otherSchool = School::factory()->create();
        $this->teacher($otherSchool);

        $secondClass = $this->schoolClass($year, 'B');

        $this->assign($teacher, $subject, $semester, $class);
        $this->assign($teacher, $subject, $semester, $secondClass);

        $this->activatePeriod($year, $semester);

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('teacherSummary', [
                'total' => 2,
                'active' => 1,
            ]);

        $this->actingAs($teacher)
            ->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertViewHas('teachingSummary', [
                'assignments' => 2,
                'subjects' => 1,
                'classes' => 2,
            ])
            ->assertSee('Penugasan Efektif');
    }

    // 23
    public function test_database_rejects_assignment_with_foreign_school_teacher(): void
    {
        [$year, $semester, $subject, $class] = $this->fixture();

        $otherSchool = School::factory()->create();
        $foreignTeacher = $this->teacher($otherSchool);

        $this->expectException(QueryException::class);

        DB::table('teacher_assignments')->insert([
            'school_id' => $this->school->id,
            'teacher_id' => $foreignTeacher->id,
            'subject_id' => $subject->id,
            'academic_year_id' => $year->id,
            'semester_id' => $semester->id,
            'school_class_id' => $class->id,
            'is_active' => true,
        ]);
    }
}