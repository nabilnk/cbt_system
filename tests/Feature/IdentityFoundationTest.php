<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\School;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class IdentityFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware([
            'web',
            'auth',
            'account.active',
            'role:admin',
        ])->get('/__test/identity/users', function () {
            Gate::authorize('viewAny', User::class);

            $users = User::query()
                ->forSchool(auth()->user()->school_id)
                ->orderBy('id')
                ->pluck('id');

            return response()->json([
                'ids' => $users,
            ]);
        });

        Route::middleware([
            'web',
            'auth',
            'account.active',
            'role:admin',
        ])->get('/__test/identity/users/{id}', function ($id) {
            $target = User::query()
                ->forSchool(auth()->user()->school_id)
                ->findOrFail($id);

            Gate::authorize('view', $target);

            return response()->json([
                'id' => $target->id,
            ]);
        });
    }

    public function test_user_belongs_to_a_school(): void
    {
        $school = School::factory()->create();

        $user = User::factory()
            ->for($school)
            ->admin()
            ->create();

        $this->assertTrue($user->school->is($school));

        $this->assertTrue(
            $school->users()->whereKey($user->id)->exists()
        );
    }

    public function test_roles_are_cast_correctly(): void
    {
        $admin = User::factory()->admin()->create();

        $teacher = User::factory()->teacher()->create();

        $student = User::factory()->student()->create();

        $this->assertSame(UserRole::Admin, $admin->role);

        $this->assertTrue($admin->isAdmin());

        $this->assertTrue($teacher->isTeacher());

        $this->assertTrue($student->isStudent());

        $this->assertFalse($student->isAdmin());

        $this->assertNull($student->email);

        $this->assertMatchesRegularExpression(
            '/^\d{10}$/',
            $student->nisn
        );
    }

    public function test_password_is_hashed(): void
    {
        $user = User::factory()->create([
            'password' => 'TestingPassword123!',
        ]);

        $this->assertNotSame(
            'TestingPassword123!',
            $user->password
        );

        $this->assertTrue(
            Hash::check(
                'TestingPassword123!',
                $user->password
            )
        );

        $this->assertArrayNotHasKey(
            'password',
            $user->toArray()
        );
    }

    public function test_admin_only_lists_users_from_own_school(): void
    {
        $schoolA = School::factory()->create();

        $schoolB = School::factory()->create();

        $admin = User::factory()
            ->for($schoolA)
            ->admin()
            ->create();

        $teacherA = User::factory()
            ->for($schoolA)
            ->teacher()
            ->create();

        User::factory()
            ->for($schoolB)
            ->student()
            ->create();

        $this->actingAs($admin)
            ->getJson('/__test/identity/users')
            ->assertOk()
            ->assertExactJson([
                'ids' => [
                    $admin->id,
                    $teacherA->id,
                ],
            ]);
    }

    public function test_admin_cannot_access_another_school_user(): void
    {
        $schoolA = School::factory()->create();

        $schoolB = School::factory()->create();

        $admin = User::factory()
            ->for($schoolA)
            ->admin()
            ->create();

        $target = User::factory()
            ->for($schoolB)
            ->student()
            ->create();

        $this->assertFalse(
            Gate::forUser($admin)->allows('view', $target)
        );

        $this->actingAs($admin)
            ->getJson("/__test/identity/users/{$target->id}")
            ->assertNotFound();
    }

    public function test_admin_can_access_user_from_own_school(): void
    {
        $school = School::factory()->create();

        $admin = User::factory()
            ->for($school)
            ->admin()
            ->create();

        $student = User::factory()
            ->for($school)
            ->student()
            ->create();

        $this->actingAs($admin)
            ->getJson("/__test/identity/users/{$student->id}")
            ->assertOk()
            ->assertJsonPath('id', $student->id);
    }

    public function test_teacher_cannot_access_admin_route(): void
    {
        $teacher = User::factory()
            ->teacher()
            ->create();

        $this->actingAs($teacher)
            ->getJson('/__test/identity/users')
            ->assertForbidden();
    }

    public function test_student_cannot_access_admin_route(): void
    {
        $student = User::factory()
            ->student()
            ->create();

        $this->actingAs($student)
            ->getJson('/__test/identity/users')
            ->assertForbidden();
    }

    public function test_inactive_user_is_denied(): void
    {
        $admin = User::factory()
            ->admin()
            ->inactive()
            ->create();

        $this->actingAs($admin)
            ->getJson('/__test/identity/users')
            ->assertForbidden();
    }

    public function test_inactive_school_is_denied(): void
    {
        $school = School::factory()
            ->inactive()
            ->create();

        $admin = User::factory()
            ->for($school)
            ->admin()
            ->create();

        $this->actingAs($admin)
            ->getJson('/__test/identity/users')
            ->assertForbidden();
    }

    public function test_guest_cannot_access_protected_route(): void
    {
        $this->getJson('/__test/identity/users')
            ->assertUnauthorized();
    }
}