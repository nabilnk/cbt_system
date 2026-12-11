<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private const PASSWORD = 'TestingPassword123!';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->school = School::factory()->create();

        config([
            'cbt.school_code' => $this->school->code,
            'cbt.auth.max_attempts' => 5,
            'cbt.auth.decay_seconds' => 60,
        ]);
    }

    public function test_login_portals_can_be_opened(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/siswa/login')->assertRedirect('/login');

        $this->get('/staff/login')
            ->assertOk()
            ->assertSee('Portal Admin &amp; Guru', false)
            ->assertSee('action="'.route('staff.login.store').'"', false)
            ->assertSee('href="'.route('login').'"', false)
            ->assertSee($this->school->name);

        $this->get('/login')
            ->assertOk()
            ->assertSee('Portal Siswa')
            ->assertSee('action="'.route('student.login.store').'"', false)
            ->assertSee('href="'.route('staff.login').'"', false)
            ->assertSee('NISN');
    }

    public function test_admin_can_login(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create([
                'password' => self::PASSWORD,
            ]);

        $this->post(route('staff.login.store'), [
            'email' => $admin->email,
            'password' => self::PASSWORD,
        ])->assertRedirect(
            route('admin.dashboard')
        );

        $this->assertAuthenticatedAs($admin);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee($admin->name);
    }

    public function test_teacher_can_login(): void
    {
        $teacher = User::factory()
            ->for($this->school)
            ->teacher()
            ->create([
                'password' => self::PASSWORD,
            ]);

        $this->post(route('staff.login.store'), [
            'email' => $teacher->email,
            'password' => self::PASSWORD,
        ])->assertRedirect(
            route('teacher.dashboard')
        );

        $this->assertAuthenticatedAs($teacher);

        $this->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee($teacher->name);
    }

    public function test_student_can_login_using_nisn(): void
    {
        $student = User::factory()
            ->for($this->school)
            ->student()
            ->create([
                'nisn' => '0012345678',
                'password' => self::PASSWORD,
                'remember_token' => null,
            ]);

        $this->post(route('student.login.store'), [
            'nisn' => '0012345678',
            'password' => self::PASSWORD,

            // Students must not enable remember me
            // by manipulating the submitted request.
            'remember' => true,

        ])->assertRedirect(
            route('student.dashboard')
        );

        $this->assertAuthenticatedAs($student);

        $this->assertNull(
            $student->fresh()->remember_token
        );

        $this->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee($student->name);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create([
                'password' => self::PASSWORD,
            ]);

        $this->from(route('staff.login'))
            ->post(route('staff.login.store'), [
                'email' => $admin->email,
                'password' => 'IncorrectPassword',
            ])
            ->assertRedirect(route('staff.login'))
            ->assertSessionHasErrors('auth');

        $this->assertGuest();
    }

    public function test_invalid_nisn_is_rejected(): void
    {
        $this->from(route('login'))
            ->post(route('student.login.store'), [
                'nisn' => '12345',
                'password' => self::PASSWORD,
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('nisn');

        $this->assertGuest();
    }

    public function test_student_cannot_use_staff_portal(): void
    {
        $student = User::factory()
            ->for($this->school)
            ->student()
            ->create([
                'email' => 'student@example.com',
                'password' => self::PASSWORD,
            ]);

        $this->from(route('staff.login'))
            ->post(route('staff.login.store'), [
                'email' => $student->email,
                'password' => self::PASSWORD,
            ])
            ->assertSessionHasErrors('auth');

        $this->assertGuest();
    }

    public function test_staff_cannot_use_student_portal(): void
    {
        $teacher = User::factory()
            ->for($this->school)
            ->teacher()
            ->create([
                'nisn' => '0012345678',
                'password' => self::PASSWORD,
            ]);

        $this->from(route('login'))
            ->post(route('student.login.store'), [
                'nisn' => $teacher->nisn,
                'password' => self::PASSWORD,
            ])
            ->assertSessionHasErrors('auth');

        $this->assertGuest();
    }

    public function test_inactive_account_cannot_login(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->inactive()
            ->create([
                'password' => self::PASSWORD,
            ]);

        $this->from(route('staff.login'))
            ->post(route('staff.login.store'), [
                'email' => $admin->email,
                'password' => self::PASSWORD,
            ])
            ->assertSessionHasErrors('auth');

        $this->assertGuest();
    }

    public function test_inactive_school_cannot_login(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create([
                'password' => self::PASSWORD,
            ]);

        $this->school->is_active = false;
        $this->school->save();

        $this->from(route('staff.login'))
            ->post(route('staff.login.store'), [
                'email' => $admin->email,
                'password' => self::PASSWORD,
            ])
            ->assertSessionHasErrors('auth');

        $this->assertGuest();
    }

    public function test_login_is_restricted_to_configured_school(): void
    {
        $otherSchool = School::factory()->create();

        $admin = User::factory()
            ->for($otherSchool)
            ->admin()
            ->create([
                'password' => self::PASSWORD,
            ]);

        $this->from(route('staff.login'))
            ->post(route('staff.login.store'), [
                'email' => $admin->email,
                'password' => self::PASSWORD,
            ])
            ->assertSessionHasErrors('auth');

        $this->assertGuest();
    }

    public function test_same_nisn_in_different_schools_is_isolated(): void
    {
        $otherSchool = School::factory()->create();

        $localStudent = User::factory()
            ->for($this->school)
            ->student()
            ->create([
                'nisn' => '0012345678',
                'password' => self::PASSWORD,
            ]);

        $otherStudent = User::factory()
            ->for($otherSchool)
            ->student()
            ->create([
                'nisn' => '0012345678',
                'password' => 'OtherSchoolPassword123!',
            ]);

        $this->from(route('login'))
            ->post(route('student.login.store'), [
                'nisn' => $otherStudent->nisn,
                'password' => 'OtherSchoolPassword123!',
            ])
            ->assertSessionHasErrors('auth');

        $this->assertGuest();

        $this->post(route('student.login.store'), [
            'nisn' => $localStudent->nisn,
            'password' => self::PASSWORD,
        ])->assertRedirect(
            route('student.dashboard')
        );

        $this->assertAuthenticatedAs($localStudent);
    }

    public function test_login_is_rate_limited_after_five_failures(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create([
                'password' => self::PASSWORD,
            ]);

        for ($attempt = 0; $attempt < 5; $attempt++) {

            $this->from(route('staff.login'))
                ->post(route('staff.login.store'), [
                    'email' => $admin->email,
                    'password' => 'WrongPassword',
                ])
                ->assertSessionHasErrors('auth');
        }

        $this->from(route('staff.login'))
            ->post(route('staff.login.store'), [
                'email' => $admin->email,
                'password' => self::PASSWORD,
            ])
            ->assertSessionHasErrors('auth');

        $message = session('errors')->first('auth');

        $this->assertStringContainsString(
            'Terlalu banyak percobaan login',
            $message
        );

        $this->assertGuest();
    }

    public function test_staff_can_use_remember_me(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create([
                'password' => self::PASSWORD,
                'remember_token' => null,
            ]);

        $this->post(route('staff.login.store'), [
            'email' => $admin->email,
            'password' => self::PASSWORD,
            'remember' => true,
        ])->assertRedirect(
            route('admin.dashboard')
        );

        $this->assertAuthenticatedAs($admin);

        $this->assertNotEmpty(
            $admin->fresh()->remember_token
        );
    }

    public function test_guests_are_redirected_to_correct_portal(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('staff.login'));

        $this->get(route('teacher.dashboard'))
            ->assertRedirect(route('staff.login'));

        $this->get(route('student.dashboard'))
            ->assertRedirect(route('login'));

        $this->get(route('results.student.show', ['attempt' => 1]))
            ->assertRedirect(route('login'));
    }

    public function test_authenticated_user_cannot_open_login_page(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        $this->actingAs($admin)
            ->get(route('staff.login'))
            ->assertRedirect(route('dashboard'));

        $this->get(route('login'))
            ->assertRedirect(route('dashboard'));

        $this->get(route('dashboard'))
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_wrong_role_cannot_access_dashboard(): void
    {
        $student = User::factory()
            ->for($this->school)
            ->student()
            ->create();

        $this->actingAs($student)
            ->get(route('admin.dashboard'))
            ->assertForbidden();

        $this->get(route('teacher.dashboard'))
            ->assertForbidden();
    }

    public function test_inactive_logged_in_user_is_logged_out(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->inactive()
            ->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('staff.login'))
            ->assertSessionHasErrors('auth');

        $this->assertGuest();
    }

    public function test_student_can_logout(): void
    {
        $student = User::factory()
            ->for($this->school)
            ->student()
            ->create();

        $this->actingAs($student)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();

        $this->get(route('student.dashboard'))
            ->assertRedirect(route('login'));
    }
}
