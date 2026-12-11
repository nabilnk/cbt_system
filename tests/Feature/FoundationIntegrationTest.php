<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FoundationIntegrationTest extends TestCase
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

    public function test_user_from_another_school_is_logged_out(): void
    {
        $otherSchool = School::factory()->create();

        $admin = User::factory()
            ->for($otherSchool)
            ->admin()
            ->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('staff.login'))
            ->assertSessionHasErrors('auth');

        $this->assertGuest();
    }

    public function test_cross_school_json_request_is_denied(): void
    {
        $otherSchool = School::factory()->create();

        $student = User::factory()
            ->for($otherSchool)
            ->student()
            ->create();

        $this->actingAs($student)
            ->getJson(route('student.dashboard'))
            ->assertForbidden();

        $this->assertGuest();
    }

    public function test_inactive_account_json_request_ends_session(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        $this->actingAs($admin);

        $admin->is_active = false;

        $admin->save();

        $this->getJson(route('admin.dashboard'))
            ->assertForbidden();

        $this->assertGuest();
    }

    public function test_inactive_school_json_request_ends_session(): void
    {
        $teacher = User::factory()
            ->for($this->school)
            ->teacher()
            ->create();

        $this->actingAs($teacher);

        $this->school->is_active = false;

        $this->school->save();

        $teacher->unsetRelation('school');

        $this->getJson(route('teacher.dashboard'))
            ->assertForbidden();

        $this->assertGuest();
    }

    public function test_logout_invalidates_session_data(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        $this->actingAs($admin)
            ->withSession([
                'foundation_probe' => 'session-data',
                '_token' => 'old-csrf-token',
            ]);

        $this->post(route('logout'))
            ->assertRedirect(route('staff.login'))
            ->assertSessionMissing('foundation_probe');

        $this->assertGuest();

        $this->assertNotEmpty(session()->token());

        $this->assertNotSame(
            'old-csrf-token',
            session()->token()
        );
    }

    public function test_logout_cannot_be_accessed_using_get(): void
    {
        $admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        $this->actingAs($admin)
            ->get(route('logout'))
            ->assertStatus(405);

        $this->assertAuthenticatedAs($admin);
    }

    public function test_duplicate_nisn_in_same_school_is_rejected(): void
    {
        User::factory()
            ->for($this->school)
            ->student()
            ->create([
                'nisn' => '0012345678',
            ]);

        $this->expectException(QueryException::class);

        User::factory()
            ->for($this->school)
            ->student()
            ->create([
                'nisn' => '0012345678',
            ]);
    }

    public function test_user_cannot_belong_to_nonexistent_school(): void
    {
        $this->expectException(QueryException::class);

        User::factory()
            ->teacher()
            ->create([
                'school_id' => 999999999,
            ]);
    }

    public function test_school_with_existing_users_cannot_be_deleted(): void
    {
        User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        $this->expectException(QueryException::class);

        $this->school->delete();
    }
}