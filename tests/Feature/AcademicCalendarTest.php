<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\Semester;
use App\Models\User;
use App\Services\Academic\AcademicCalendarService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcademicCalendarTest extends TestCase
{
    use RefreshDatabase;

    private School $school;
    private User $admin;
    private AcademicCalendarService $calendar;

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

        $this->calendar = app(
            AcademicCalendarService::class
        );
    }

    private function createYear(
        int $start = 2026,
        ?School $school = null
    ): AcademicYear {
        return $this->calendar->saveYear(
            $school ?? $this->school,
            [
                'starts_on' => $start . '-07-01',
                'ends_on' => ($start + 1) . '-06-30',
            ]
        );
    }

    private function createSemester(
        AcademicYear $year,
        int $number
    ): Semester {
        $start = (int) $year->starts_on->format('Y');

        $data = $number === 1
            ? [
                'number' => 1,
                'starts_on' => $start . '-07-01',
                'ends_on' => $start . '-12-31',
            ]
            : [
                'number' => 2,
                'starts_on' => ($start + 1) . '-01-01',
                'ends_on' => ($start + 1) . '-06-30',
            ];

        return $this->calendar->saveSemester(
            $year->school,
            $year->id,
            $data
        );
    }

    public function test_admin_can_open_academic_year_pages(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.academic-years.index'))
            ->assertOk()
            ->assertSee('Tahun Ajaran')
            ->assertSee('Belum ada tahun ajaran');

        $this->get(route('admin.academic-years.create'))
            ->assertOk()
            ->assertSee('Tanggal Mulai');
    }

    public function test_admin_can_create_and_update_year(): void
    {
        $this->actingAs($this->admin)
            ->post(
                route('admin.academic-years.store'),
                [
                    'starts_on' => '2026-07-01',
                    'ends_on' => '2027-06-30',
                ]
            )
            ->assertSessionHasNoErrors();

        $year = $this->school->academicYears()
            ->firstOrFail();

        $this->assertSame('2026/2027', $year->label);
        $this->assertFalse($year->is_active);

        $this->get(route('admin.academic-years.edit', $year->id))
            ->assertOk()
            ->assertSee('2026/2027');

        $this->patch(
            route('admin.academic-years.update', $year->id),
            [
                'starts_on' => '2026-07-10',
                'ends_on' => '2027-06-25',
            ]
        )->assertSessionHasNoErrors();

        $updated = $year->fresh();

        $this->assertNotNull($updated);

        $this->assertSame(
            '2026-07-10',
            $updated->starts_on->toDateString()
        );

        $this->assertSame(
            '2027-06-25',
            $updated->ends_on->toDateString()
        );
    }

    public function test_search_and_status_filter_work(): void
    {
        $active = $this->createYear(2026);

        $this->createYear(2025);

        $this->calendar->activateYear(
            $this->school,
            $active->id
        );

        $this->actingAs($this->admin)
            ->get(route('admin.academic-years.index', [
                'q' => '2025/2026',
                'status' => 'inactive',
            ]))
            ->assertOk()
            ->assertViewHas(
                'years',
                fn($years) =>
                    $years->total() === 1
                    && $years->items()[0]->label === '2025/2026'
            );

        $this->get(route('admin.academic-years.index', [
            'status' => 'active',
        ]))
            ->assertOk()
            ->assertViewHas(
                'years',
                fn($years) =>
                    $years->total() === 1
                    && $years->items()[0]->id === $active->id
            );
    }

    public function test_duplicate_and_overlapping_years_are_rejected(): void
    {
        $this->createYear();

        $this->actingAs($this->admin)
            ->post(
                route('admin.academic-years.store'),
                [
                    'starts_on' => '2026-08-01',
                    'ends_on' => '2027-07-31',
                ]
            )
            ->assertSessionHasErrors('starts_on');

        $this->post(
            route('admin.academic-years.store'),
            [
                'starts_on' => '2027-06-01',
                'ends_on' => '2028-06-30',
            ]
        )->assertSessionHasErrors('starts_on');

        $this->assertSame(
            1,
            $this->school->academicYears()->count()
        );
    }

    public function test_invalid_academic_year_dates_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post(
                route('admin.academic-years.store'),
                [
                    'starts_on' => '2026-07-01',
                    'ends_on' => '2026-12-31',
                ]
            )
            ->assertSessionHasErrors('ends_on');

        $this->post(
            route('admin.academic-years.store'),
            [
                'starts_on' => '2026-07-01',
                'ends_on' => '2026-06-30',
            ]
        )->assertSessionHasErrors('ends_on');

        $this->assertDatabaseCount('academic_years', 0);
    }

    public function test_admin_can_create_and_update_semesters(): void
    {
        $year = $this->createYear();

        $this->actingAs($this->admin)
            ->get(
                route(
                    'admin.academic-years.semesters.create',
                    $year->id
                )
            )
            ->assertOk()
            ->assertSee('Tambah Semester');

        $this->post(
            route(
                'admin.academic-years.semesters.store',
                $year->id
            ),
            [
                'number' => 1,
                'starts_on' => '2026-07-01',
                'ends_on' => '2026-12-31',
            ]
        )->assertSessionHasNoErrors();

        $semester = $year->semesters()->firstOrFail();

        $this->get(
            route(
                'admin.academic-years.semesters.edit',
                [$year->id, $semester->id]
            )
        )->assertOk();

        $this->patch(
            route(
                'admin.academic-years.semesters.update',
                [$year->id, $semester->id]
            ),
            [
                'number' => 1,
                'starts_on' => '2026-07-05',
                'ends_on' => '2026-12-20',
            ]
        )->assertSessionHasNoErrors();

        $updated = $semester->fresh();

        $this->assertNotNull($updated);

        $this->assertSame(
            '2026-07-05',
            $updated->starts_on->toDateString()
        );

        $this->assertSame(
            '2026-12-20',
            $updated->ends_on->toDateString()
        );

        $this->post(
            route(
                'admin.academic-years.semesters.store',
                $year->id
            ),
            [
                'number' => 2,
                'starts_on' => '2027-01-01',
                'ends_on' => '2027-06-30',
            ]
        )->assertSessionHasNoErrors();

        $this->assertSame(
            2,
            $year->semesters()->count()
        );
    }

    public function test_invalid_semester_periods_are_rejected(): void
    {
        $year = $this->createYear();

        $this->createSemester($year, 1);

        $this->actingAs($this->admin);

        $url = route(
            'admin.academic-years.semesters.store',
            $year->id
        );

        $this->post($url, [
            'number' => 1,
            'starts_on' => '2026-07-01',
            'ends_on' => '2026-12-30',
        ])->assertSessionHasErrors('number');

        $this->post($url, [
            'number' => 2,
            'starts_on' => '2027-01-01',
            'ends_on' => '2027-07-01',
        ])->assertSessionHasErrors('starts_on');

        $this->post($url, [
            'number' => 2,
            'starts_on' => '2026-12-01',
            'ends_on' => '2027-06-30',
        ])->assertSessionHasErrors('starts_on');

        $this->assertSame(
            1,
            $year->semesters()->count()
        );
    }

    public function test_year_activation_preserves_school_isolation(): void
    {
        $old = $this->createYear(2025);
        $new = $this->createYear(2026);

        $oldSemester = $this->createSemester($old, 1);

        $otherSchool = School::factory()->create();

        $otherYear = $this->createYear(2026, $otherSchool);

        $this->calendar->activateYear(
            $otherSchool,
            $otherYear->id
        );

        $this->calendar->activateYear(
            $this->school,
            $old->id
        );

        $this->calendar->activateSemester(
            $this->school,
            $old->id,
            $oldSemester->id
        );

        $this->actingAs($this->admin)
            ->patch(
                route('admin.academic-years.activate', $new->id)
            )
            ->assertSessionHasNoErrors();

        $this->assertFalse($old->fresh()->is_active);
        $this->assertTrue($new->fresh()->is_active);
        $this->assertFalse($oldSemester->fresh()->is_active);
        $this->assertTrue($otherYear->fresh()->is_active);

        $this->assertSame(
            1,
            $this->school->academicYears()
                ->where('is_active', true)
                ->count()
        );
    }

    public function test_semester_activation_requires_active_year(): void
    {
        $year = $this->createYear();
        $first = $this->createSemester($year, 1);
        $second = $this->createSemester($year, 2);

        $this->actingAs($this->admin);

        $this->patch(
            route(
                'admin.academic-years.semesters.activate',
                [$year->id, $first->id]
            )
        )->assertSessionHasErrors('semester');

        $this->calendar->activateYear(
            $this->school,
            $year->id
        );

        $this->patch(
            route(
                'admin.academic-years.semesters.activate',
                [$year->id, $first->id]
            )
        )->assertSessionHasNoErrors();

        $this->assertTrue($first->fresh()->is_active);

        $this->patch(
            route(
                'admin.academic-years.semesters.activate',
                [$year->id, $second->id]
            )
        )->assertSessionHasNoErrors();

        $this->assertFalse($first->fresh()->is_active);
        $this->assertTrue($second->fresh()->is_active);

        $this->patch(
            route('admin.academic-years.activate', $year->id)
        )->assertSessionHasNoErrors();

        $this->assertTrue($second->fresh()->is_active);
    }

    public function test_year_cannot_exclude_existing_semester_dates(): void
    {
        $year = $this->createYear();

        $this->createSemester($year, 1);

        $this->actingAs($this->admin)
            ->patch(
                route('admin.academic-years.update', $year->id),
                [
                    'starts_on' => '2026-08-01',
                    'ends_on' => '2027-06-30',
                ]
            )
            ->assertSessionHasErrors('ends_on');

        $this->assertSame(
            '2026-07-01',
            $year->fresh()->starts_on->toDateString()
        );
    }

    public function test_active_and_referenced_periods_cannot_be_deleted(): void
    {
        $year = $this->createYear();
        $semester = $this->createSemester($year, 1);

        $this->actingAs($this->admin)
            ->delete(
                route('admin.academic-years.destroy', $year->id)
            )
            ->assertSessionHasErrors('academic_year');

        $this->calendar->activateYear(
            $this->school,
            $year->id
        );

        $this->calendar->activateSemester(
            $this->school,
            $year->id,
            $semester->id
        );

        $this->delete(
            route(
                'admin.academic-years.semesters.destroy',
                [$year->id, $semester->id]
            )
        )->assertSessionHasErrors('semester');

        $this->delete(
            route('admin.academic-years.destroy', $year->id)
        )->assertSessionHasErrors('academic_year');

        $this->assertDatabaseHas('academic_years', [
            'id' => $year->id,
        ]);

        $this->assertDatabaseHas('semesters', [
            'id' => $semester->id,
        ]);
    }

    public function test_inactive_periods_can_be_deleted(): void
    {
        $year = $this->createYear();
        $semester = $this->createSemester($year, 1);

        $this->actingAs($this->admin)
            ->delete(
                route(
                    'admin.academic-years.semesters.destroy',
                    [$year->id, $semester->id]
                )
            )
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('semesters', [
            'id' => $semester->id,
        ]);

        $this->delete(
            route('admin.academic-years.destroy', $year->id)
        )->assertRedirect(
                route('admin.academic-years.index')
            );

        $this->assertDatabaseMissing('academic_years', [
            'id' => $year->id,
        ]);
    }

    public function test_cross_school_resources_are_not_accessible(): void
    {
        $ownYear = $this->createYear();

        $otherSchool = School::factory()->create();
        $otherYear = $this->createYear(2026, $otherSchool);
        $otherSemester = $this->createSemester($otherYear, 1);

        $this->actingAs($this->admin)
            ->get(
                route('admin.academic-years.edit', $otherYear->id)
            )
            ->assertNotFound();

        $this->patch(
            route('admin.academic-years.activate', $otherYear->id)
        )->assertNotFound();

        $this->delete(
            route('admin.academic-years.destroy', $otherYear->id)
        )->assertNotFound();

        $this->get(
            route(
                'admin.academic-years.semesters.edit',
                [$ownYear->id, $otherSemester->id]
            )
        )->assertNotFound();

        $this->assertFalse($otherYear->fresh()->is_active);
    }

    public function test_protected_fields_and_non_admin_access_are_rejected(): void
    {
        $otherSchool = School::factory()->create();

        $this->actingAs($this->admin)
            ->post(
                route('admin.academic-years.store'),
                [
                    'starts_on' => '2026-07-01',
                    'ends_on' => '2027-06-30',
                    'school_id' => $otherSchool->id,
                    'is_active' => true,
                ]
            )
            ->assertSessionHasErrors([
                'school_id',
                'is_active',
            ]);

        foreach (['teacher', 'student'] as $role) {
            $user = User::factory()
                        ->for($this->school)
                ->{$role}()
                    ->create();

            $this->actingAs($user)
                ->get(route('admin.academic-years.index'))
                ->assertForbidden();

            $this->post(
                route('admin.academic-years.store'),
                [
                    'starts_on' => '2026-07-01',
                    'ends_on' => '2027-06-30',
                ]
            )->assertForbidden();
        }

        $this->assertDatabaseCount('academic_years', 0);
    }

    public function test_dashboard_displays_current_academic_period(): void
    {
        $year = $this->createYear();
        $semester = $this->createSemester($year, 1);

        $this->calendar->activateYear(
            $this->school,
            $year->id
        );

        $this->calendar->activateSemester(
            $this->school,
            $year->id,
            $semester->id
        );

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('2026/2027')
            ->assertSee('Semester Ganjil');

        $student = User::factory()
            ->for($this->school)
            ->student()
            ->create();

        $this->actingAs($student)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('Sesi Ujian')
            ->assertDontSee('2026/2027')
            ->assertDontSee('Semester Ganjil')
            ->assertDontSee('Kelola Tahun Ajaran');
    }

    public function test_database_rejects_cross_school_semester_relation(): void
    {
        $year = $this->createYear();
        $otherSchool = School::factory()->create();

        $this->expectException(QueryException::class);

        $semester = new Semester([
            'number' => 1,
            'starts_on' => '2026-07-01',
            'ends_on' => '2026-12-31',
        ]);

        $semester->school_id = $otherSchool->id;
        $semester->academic_year_id = $year->id;

        $semester->save();
    }
}
