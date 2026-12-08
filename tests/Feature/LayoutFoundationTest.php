<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LayoutFoundationTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->school = School::factory()->create();

        config([
            'cbt.school_code' => $this->school->code,
        ]);
    }

    public function test_admin_dashboard_uses_staff_layout(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-testid="staff-sidebar"', false)
            ->assertSee($admin->name)
            ->assertSee($this->school->name)
            ->assertSee('User Guru')
            ->assertSee('Pengaturan');
    }

    public function test_teacher_menu_is_restricted(): void
    {
        $teacher = User::factory()
            ->for($this->school)
            ->teacher()
            ->create();

        $this->actingAs($teacher)
            ->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('data-testid="staff-sidebar"', false)
            ->assertSee('Bank Soal')
            ->assertSee('Monitoring')
            ->assertDontSee('User Guru')
            ->assertDontSee('Pengaturan');
    }

    public function test_student_dashboard_uses_student_layout(): void
    {
        $student = User::factory()
            ->for($this->school)
            ->student()
            ->create([
                'nisn' => '0012345678',
            ]);

        $this->actingAs($student)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('data-testid="student-layout"', false)
            ->assertSee($student->name)
            ->assertSee('0012345678')
            ->assertSee('Sesi Ujian')
            ->assertDontSee('data-testid="staff-sidebar"', false);
    }

    public function test_dashboard_menu_has_active_state(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('aria-current="page"', false)
            ->assertSee('cbt-nav-item is-active', false);
    }

    public function test_pending_modules_are_disabled(): void
    {
        config(['navigation' => [
            ...config('navigation'),
            [
                'label' => 'Modul uji',
                'items' => [
                    [
                        'label' => 'Modul belum tersedia',
                        'icon' => 'dashboard',
                        'route' => 'admin.qa-unavailable-module.index',
                        'roles' => ['admin'],
                    ],
                ],
            ],
        ]]);

        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('data-testid="pending-menu"', false)
            ->assertSee('aria-disabled="true"', false)
            ->assertSee('Bank Soal');
    }
}