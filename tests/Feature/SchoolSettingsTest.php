<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use App\Services\Schools\LicenseService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SchoolSettingsTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        Storage::fake('local');

        $this->school = School::factory()->create();

        $this->admin = User::factory()
            ->for($this->school)
            ->admin()
            ->create();

        config([
            'cbt.school_code' => $this->school->code,
        ]);
    }

    private function settingsData(array $extra = []): array
    {
        return array_merge([
            'name' => 'Sekolah Testing',
            'app_name' => 'CBT Testing',
        ], $extra);
    }

    public function test_admin_can_open_school_settings(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Pengaturan Sekolah')
            ->assertSee('Informasi Lisensi')
            ->assertSee($this->school->name);

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Informasi Lisensi');
    }

    public function test_admin_can_update_school_branding(): void
    {
        $this->actingAs($this->admin)
            ->patch(
                route('admin.settings.update'),
                $this->settingsData()
            )
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('schools', [
            'id' => $this->school->id,
            'name' => 'Sekolah Testing',
            'app_name' => 'CBT Testing',
        ]);

        // Reload authenticated user and school relationship.
        $this->actingAs(
            $this->admin->fresh(['school'])
        );

        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('CBT Testing')
            ->assertSee('Sekolah Testing');

        $this->post(route('logout'));

        $this->assertGuest();

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('CBT Testing');

        $this->get(route('student.login'))
            ->assertOk()
            ->assertSee('CBT Testing');
    }

    public function test_admin_can_upload_school_logo(): void
    {
        $logo = UploadedFile::fake()
            ->image('logo.png', 300, 300);

        $this->actingAs($this->admin)
            ->patch(
                route('admin.settings.update'),
                $this->settingsData([
                    'logo' => $logo,
                ])
            )
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHasNoErrors();

        $path = $this->school->fresh()->logo_path;

        $this->assertNotNull($path);

        $this->assertStringStartsWith(
            'school-branding/' . $this->school->id . '/',
            $path
        );

        Storage::disk('local')->assertExists($path);

        $this->post(route('logout'));

        $this->assertGuest();

        $this->get(route('branding.logo'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_replacing_logo_removes_old_file(): void
    {
        $this->actingAs($this->admin);

        $this->patch(
            route('admin.settings.update'),
            $this->settingsData([
                'logo' => UploadedFile::fake()
                    ->image('old.png', 200, 200),
            ])
        )->assertSessionHasNoErrors();

        $oldPath = $this->school->fresh()->logo_path;

        $this->assertNotNull($oldPath);

        $this->patch(
            route('admin.settings.update'),
            $this->settingsData([
                'logo' => UploadedFile::fake()
                    ->image('new.png', 300, 300),
            ])
        )->assertSessionHasNoErrors();

        $newPath = $this->school->fresh()->logo_path;

        $this->assertNotNull($newPath);

        $this->assertNotSame($oldPath, $newPath);

        Storage::disk('local')->assertMissing($oldPath);

        Storage::disk('local')->assertExists($newPath);
    }

    public function test_admin_can_remove_school_logo(): void
    {
        $this->actingAs($this->admin);

        $this->patch(
            route('admin.settings.update'),
            $this->settingsData([
                'logo' => UploadedFile::fake()
                    ->image('logo.png'),
            ])
        )->assertSessionHasNoErrors();

        $oldPath = $this->school->fresh()->logo_path;

        $this->assertNotNull($oldPath);

        $this->patch(
            route('admin.settings.update'),
            $this->settingsData([
                'remove_logo' => '1',
            ])
        )->assertSessionHasNoErrors();

        $this->assertNull(
            $this->school->fresh()->logo_path
        );

        Storage::disk('local')->assertMissing($oldPath);

        $this->get(route('branding.logo'))
            ->assertNotFound();
    }

    public function test_invalid_logo_file_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->from(route('admin.settings.edit'))
            ->patch(
                route('admin.settings.update'),
                $this->settingsData([
                    'logo' => UploadedFile::fake()
                        ->create(
                            'document.pdf',
                            100,
                            'application/pdf'
                        ),
                ])
            )
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHasErrors('logo');

        $this->assertNull(
            $this->school->fresh()->logo_path
        );
    }

    public function test_admin_cannot_modify_protected_settings(): void
    {
        $otherSchool = School::factory()->create();

        $this->school->license()->create([
            'expires_on' => '2027-12-31',
            'student_limit' => 150,
        ]);

        $this->actingAs($this->admin)
            ->from(route('admin.settings.edit'))
            ->patch(
                route('admin.settings.update'),
                $this->settingsData([
                    'school_id' => $otherSchool->id,
                    'student_limit' => 999999,
                    'expires_on' => '2099-12-31',
                    'is_active' => false,
                    'code' => 'unauthorized-code',
                ])
            )
            ->assertSessionHasErrors([
                'school_id',
                'student_limit',
                'expires_on',
                'is_active',
                'code',
            ]);

        $license = $this->school->license()->first();

        $this->assertSame(
            150,
            $license->student_limit
        );

        $this->assertSame(
            '2027-12-31',
            $license->expires_on->toDateString()
        );

        $this->assertSame(
            $this->school->name,
            $this->school->fresh()->name
        );
    }

    public function test_teacher_and_student_cannot_manage_settings(): void
    {
        $teacher = User::factory()
            ->for($this->school)
            ->teacher()
            ->create();

        $student = User::factory()
            ->for($this->school)
            ->student()
            ->create();

        foreach ([$teacher, $student] as $user) {
            $this->actingAs($user)
                ->get(route('admin.settings.edit'))
                ->assertForbidden();

            $this->patch(
                route('admin.settings.update'),
                $this->settingsData()
            )->assertForbidden();
        }
    }

    public function test_operator_can_create_and_update_license(): void
    {
        $this->artisan('cbt:license', [
            'school' => $this->school->code,
            '--until' => '2027-12-31',
            '--quota' => 150,
        ])
            ->expectsConfirmation(
                'Simpan lisensi sekolah ini?',
                'yes'
            )
            ->assertExitCode(0);

        $this->assertDatabaseHas('school_licenses', [
            'school_id' => $this->school->id,
            'student_limit' => 150,
        ]);

        $this->artisan('cbt:license', [
            'school' => $this->school->code,
            '--until' => '2028-12-31',
            '--quota' => 300,
        ])
            ->expectsConfirmation(
                'Simpan lisensi sekolah ini?',
                'yes'
            )
            ->assertExitCode(0);

        $this->assertDatabaseCount('school_licenses', 1);

        $license = $this->school->license()->first();

        $this->assertSame(300, $license->student_limit);

        $this->assertSame(
            '2028-12-31',
            $license->expires_on->toDateString()
        );
    }

    public function test_license_expiry_respects_school_timezone(): void
    {
        $this->school->timezone = 'Asia/Jakarta';
        $this->school->save();

        $this->school->license()->create([
            'expires_on' => '2027-01-01',
            'student_limit' => 150,
        ]);

        $service = app(LicenseService::class);

        // 1 January 2027, 23:59:59 WIB.
        $this->travelTo(
            Carbon::parse(
                '2027-01-01 16:59:59',
                'UTC'
            )
        );

        $summary = $service->summary($this->school);

        $this->assertSame('active', $summary['status']);

        $this->assertSame(1, $summary['remaining_days']);

        $this->assertTrue(
            $service->allowsNewExam($this->school)
        );

        // 2 January 2027, 00:00:00 WIB.
        $this->travelTo(
            Carbon::parse(
                '2027-01-01 17:00:00',
                'UTC'
            )
        );

        $summary = $service->summary($this->school);

        $this->assertSame('expired', $summary['status']);

        $this->assertSame(0, $summary['remaining_days']);

        $this->assertFalse(
            $service->allowsNewExam($this->school)
        );

        $this->travelBack();
    }

    public function test_unconfigured_license_is_not_active(): void
    {
        $service = app(LicenseService::class);

        $summary = $service->summary($this->school);

        $this->assertSame(
            'unconfigured',
            $summary['status']
        );

        $this->assertSame(
            0,
            $summary['available_slots']
        );

        $this->assertFalse(
            $service->allowsNewExam($this->school)
        );

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk();
    }

    public function test_student_quota_is_school_scoped(): void
    {
        $this->school->license()->create([
            'expires_on' => '2027-12-31',
            'student_limit' => 3,
        ]);

        User::factory()
            ->for($this->school)
            ->student()
            ->create();

        User::factory()
            ->for($this->school)
            ->student()
            ->inactive()
            ->create();

        User::factory()
            ->for($this->school)
            ->teacher()
            ->create();

        $otherSchool = School::factory()->create();

        User::factory()
            ->for($otherSchool)
            ->student()
            ->count(5)
            ->create();

        $summary = app(LicenseService::class)
            ->summary($this->school);

        $this->assertSame(
            2,
            $summary['students_used']
        );

        $this->assertSame(
            1,
            $summary['available_slots']
        );
    }

    public function test_public_logo_is_school_scoped(): void
    {
        $otherSchool = School::factory()->create();

        $path = UploadedFile::fake()
            ->image('other-logo.png')
            ->store(
                'school-branding/' . $otherSchool->id,
                'local'
            );

        $otherSchool->logo_path = $path;
        $otherSchool->save();

        Storage::disk('local')->assertExists($path);

        $this->get(route('branding.logo'))
            ->assertNotFound();

        $this->assertGuest();
    }
}
