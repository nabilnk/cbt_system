<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use App\Models\User;
use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterCatalogTest extends TestCase
{
    use RefreshDatabase;

    private School $school;

    private User $admin;

    private MasterCatalogService $catalog;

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

        $this->catalog = app(MasterCatalogService::class);

        $this->calendar = app(AcademicCalendarService::class);
    }

    private function createYear(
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

    private function subjectData(array $extra = []): array
    {
        return array_merge([
            'code' => 'MTK',
            'name' => 'Matematika',
            'is_active' => '1',
        ], $extra);
    }

    private function classData(
        AcademicYear $year,
        array $extra = []
    ): array {
        return array_merge([
            'academic_year_id' => $year->id,
            'grade' => 10,
            'name' => 'A',
            'is_active' => '1',
        ], $extra);
    }

    private function createSubject(
        array $extra = [],
        ?School $school = null
    ): Subject {
        return $this->catalog->saveSubject(
            $school ?? $this->school,
            $this->subjectData($extra)
        );
    }

    private function createClass(
        AcademicYear $year,
        array $extra = []
    ): SchoolClass {
        return $this->catalog->saveSchoolClass(
            $year->school,
            $this->classData($year, $extra)
        );
    }

    public function test_admin_can_open_master_data_pages(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.subjects.index'))
            ->assertOk()
            ->assertSee('Mata Pelajaran');

        $this->get(route('admin.subjects.create'))
            ->assertOk()
            ->assertSee('Kode Mata Pelajaran');

        $this->get(route('admin.school-classes.index'))
            ->assertOk()
            ->assertSee('Kelas');
    }

    public function test_admin_can_create_and_update_subject(): void
    {
        $this->actingAs($this->admin)
            ->post(
                route('admin.subjects.store'),
                $this->subjectData(['code' => 'mtk'])
            )
            ->assertRedirect(route('admin.subjects.index'))
            ->assertSessionHasNoErrors();

        $subject = $this->school->subjects()->firstOrFail();

        $this->assertSame('MTK', $subject->code);

        $this->get(
            route('admin.subjects.edit', $subject->id)
        )
            ->assertOk()
            ->assertSee('Matematika');

        $this->patch(
            route('admin.subjects.update', $subject->id),
            $this->subjectData([
                'code' => 'MTK-W',
                'name' => 'Matematika Wajib',
                'is_active' => '0',
            ])
        )
            ->assertRedirect(route('admin.subjects.index'))
            ->assertSessionHasNoErrors();

        $updated = $subject->fresh();

        $this->assertSame('MTK-W', $updated->code);

        $this->assertSame(
            'Matematika Wajib',
            $updated->name
        );

        $this->assertFalse($updated->is_active);
    }

    public function test_duplicate_subject_code_is_school_scoped(): void
    {
        $this->createSubject();

        $this->actingAs($this->admin)
            ->post(
                route('admin.subjects.store'),
                $this->subjectData(['code' => 'mtk'])
            )
            ->assertSessionHasErrors('code');

        $otherSchool = School::factory()->create();

        $other = $this->createSubject([], $otherSchool);

        $this->assertSame('MTK', $other->code);

        $this->assertSame(
            1,
            $this->school->subjects()->count()
        );

        $this->assertDatabaseCount('subjects', 2);
    }

    public function test_invalid_and_protected_subject_fields_are_rejected(): void
    {
        $otherSchool = School::factory()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.subjects.store'), [
                'code' => 'INVALID CODE!',
                'name' => '',
                'is_active' => 'invalid',
                'school_id' => $otherSchool->id,
            ])
            ->assertSessionHasErrors([
                'code',
                'name',
                'is_active',
                'school_id',
            ]);

        $this->assertDatabaseCount('subjects', 0);
    }

    public function test_subject_must_be_inactive_before_deletion(): void
    {
        $subject = $this->createSubject();

        $this->actingAs($this->admin)
            ->delete(
                route('admin.subjects.destroy', $subject->id)
            )
            ->assertSessionHasErrors('subject');

        $this->assertDatabaseHas('subjects', [
            'id' => $subject->id,
        ]);

        $this->patch(
            route('admin.subjects.update', $subject->id),
            $this->subjectData(['is_active' => '0'])
        )->assertSessionHasNoErrors();

        $this->delete(
            route('admin.subjects.destroy', $subject->id)
        )->assertRedirect(route('admin.subjects.index'));

        $this->assertDatabaseMissing('subjects', [
            'id' => $subject->id,
        ]);
    }

    public function test_subject_search_filter_and_pagination_are_scoped(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->createSubject([
                'code' => 'MP'.$i,
                'name' => 'Mapel '.$i,
                'is_active' => '1',
            ]);
        }

        $this->createSubject([
            'code' => 'MP13',
            'name' => 'Mapel 13',
            'is_active' => '0',
        ]);

        $otherSchool = School::factory()->create();

        $this->createSubject([
            'code' => 'OTHER',
            'name' => 'Mapel Rahasia',
        ], $otherSchool);

        $this->actingAs($this->admin)
            ->get(route('admin.subjects.index', [
                'q' => 'Mapel',
                'status' => 'active',
            ]))
            ->assertOk()
            ->assertViewHas(
                'records',
                fn ($records) =>
                    $records->total() === 12
                    && $records->count() === 10
            )
            ->assertDontSee('Mapel Rahasia');

        $this->get(route('admin.subjects.index', [
            'q' => 'Mapel',
            'status' => 'active',
            'page' => 2,
        ]))
            ->assertOk()
            ->assertViewHas(
                'records',
                fn ($records) =>
                    $records->currentPage() === 2
                    && $records->count() === 2
            );
    }

    public function test_admin_can_create_and_update_class(): void
    {
        $year = $this->createYear();

        $this->calendar->activateYear(
            $this->school,
            $year->id
        );

        $this->actingAs($this->admin)
            ->get(route('admin.school-classes.create'))
            ->assertOk()
            ->assertViewHas('defaultYearId', $year->id);

        $this->post(
            route('admin.school-classes.store'),
            $this->classData($year, [
                'name' => 'rpl   1',
            ])
        )
            ->assertRedirect(
                route('admin.school-classes.index')
            )
            ->assertSessionHasNoErrors();

        $class = $this->school->schoolClasses()
            ->firstOrFail();

        $this->assertSame('10-RPL 1', $class->displayName());

        $this->get(
            route('admin.school-classes.edit', $class->id)
        )
            ->assertOk()
            ->assertSee('2026/2027');

        $this->patch(
            route('admin.school-classes.update', $class->id),
            [
                'grade' => 11,
                'name' => 'B',
                'is_active' => '0',
            ]
        )->assertSessionHasNoErrors();

        $updated = $class->fresh();

        $this->assertSame('11-B', $updated->displayName());

        $this->assertFalse($updated->is_active);

        $this->assertEquals(
            $year->id,
            $updated->academic_year_id
        );
    }

    public function test_duplicate_class_is_scoped_by_grade_year_and_school(): void
    {
        $year = $this->createYear();
        $nextYear = $this->createYear(2027);

        $this->createClass($year);

        $this->actingAs($this->admin)
            ->post(
                route('admin.school-classes.store'),
                $this->classData($year, ['name' => 'a'])
            )
            ->assertSessionHasErrors('name');

        $this->post(
            route('admin.school-classes.store'),
            $this->classData($year, ['grade' => 11])
        )->assertSessionHasNoErrors();

        $this->post(
            route('admin.school-classes.store'),
            $this->classData($nextYear)
        )->assertSessionHasNoErrors();

        $otherSchool = School::factory()->create();

        $otherYear = $this->createYear(2026, $otherSchool);

        $this->createClass($otherYear);

        $this->assertSame(
            3,
            $this->school->schoolClasses()->count()
        );

        $this->assertDatabaseCount('school_classes', 4);
    }

    public function test_invalid_class_grade_and_foreign_year_are_rejected(): void
    {
        $year = $this->createYear();

        $otherSchool = School::factory()->create();

        $otherYear = $this->createYear(2026, $otherSchool);

        $this->actingAs($this->admin)
            ->post(
                route('admin.school-classes.store'),
                $this->classData($year, ['grade' => 13])
            )
            ->assertSessionHasErrors('grade');

        $this->post(
            route('admin.school-classes.store'),
            $this->classData($otherYear)
        )->assertSessionHasErrors('academic_year_id');

        $this->assertDatabaseCount('school_classes', 0);
    }

    public function test_class_cannot_be_moved_to_another_year(): void
    {
        $year = $this->createYear();

        $nextYear = $this->createYear(2027);

        $class = $this->createClass($year);

        $this->actingAs($this->admin)
            ->patch(
                route(
                    'admin.school-classes.update',
                    $class->id
                ),
                $this->classData($nextYear)
            )
            ->assertSessionHasErrors('academic_year_id');

        $this->assertEquals(
            $year->id,
            $class->fresh()->academic_year_id
        );
    }

    public function test_class_must_be_inactive_before_deletion(): void
    {
        $year = $this->createYear();

        $class = $this->createClass($year);

        $this->actingAs($this->admin)
            ->delete(
                route('admin.school-classes.destroy', $class->id)
            )
            ->assertSessionHasErrors('school_class');

        $this->patch(
            route('admin.school-classes.update', $class->id),
            [
                'grade' => 10,
                'name' => 'A',
                'is_active' => '0',
            ]
        )->assertSessionHasNoErrors();

        $this->delete(
            route('admin.school-classes.destroy', $class->id)
        )->assertRedirect(
            route('admin.school-classes.index')
        );

        $this->assertDatabaseMissing('school_classes', [
            'id' => $class->id,
        ]);
    }

    public function test_year_with_existing_class_cannot_be_deleted(): void
    {
        $year = $this->createYear();

        $this->createClass($year, [
            'is_active' => '0',
        ]);

        $this->actingAs($this->admin)
            ->delete(
                route('admin.academic-years.destroy', $year->id)
            )
            ->assertSessionHasErrors('academic_year');

        $this->assertDatabaseHas('academic_years', [
            'id' => $year->id,
        ]);
    }

    public function test_class_search_and_year_filter_work(): void
    {
        $year = $this->createYear();

        $nextYear = $this->createYear(2027);

        $expected = $this->createClass($year);

        $this->createClass($year, [
            'name' => 'B',
            'is_active' => '0',
        ]);

        $this->createClass($nextYear);

        $this->actingAs($this->admin)
            ->get(route('admin.school-classes.index', [
                'academic_year_id' => $year->id,
                'status' => 'active',
                'q' => '10-A',
            ]))
            ->assertOk()
            ->assertViewHas(
                'records',
                fn ($records) =>
                    $records->total() === 1
                    && $records->items()[0]->id === $expected->id
            );
    }

    public function test_cross_school_master_resources_are_not_accessible(): void
    {
        $otherSchool = School::factory()->create();

        $otherYear = $this->createYear(2026, $otherSchool);

        $subject = $this->createSubject([
            'is_active' => '0',
        ], $otherSchool);

        $class = $this->createClass($otherYear, [
            'is_active' => '0',
        ]);

        $this->actingAs($this->admin)
            ->get(
                route('admin.subjects.edit', $subject->id)
            )
            ->assertNotFound();

        $this->patch(
            route('admin.subjects.update', $subject->id),
            $this->subjectData()
        )->assertNotFound();

        $this->delete(
            route('admin.subjects.destroy', $subject->id)
        )->assertNotFound();

        $this->get(
            route('admin.school-classes.edit', $class->id)
        )->assertNotFound();

        $this->patch(
            route('admin.school-classes.update', $class->id),
            [
                'grade' => 10,
                'name' => 'B',
                'is_active' => '1',
            ]
        )->assertNotFound();

        $this->delete(
            route('admin.school-classes.destroy', $class->id)
        )->assertNotFound();

        $this->get(route('admin.school-classes.index', [
            'academic_year_id' => $otherYear->id,
        ]))->assertNotFound();

        $this->assertDatabaseHas('subjects', [
            'id' => $subject->id,
            'school_id' => $otherSchool->id,
        ]);

        $this->assertDatabaseHas('school_classes', [
            'id' => $class->id,
            'school_id' => $otherSchool->id,
        ]);
    }

    public function test_teacher_and_student_cannot_manage_master_data(): void
    {
        $year = $this->createYear();

        $subject = $this->createSubject();
        $class = $this->createClass($year);

        foreach (['teacher', 'student'] as $role) {
            $user = User::factory()
                ->for($this->school)
                ->{$role}()
                ->create();

            $this->actingAs($user)
                ->get(route('admin.subjects.index'))
                ->assertForbidden();

            $this->post(
                route('admin.subjects.store'),
                $this->subjectData(['code' => 'NEW'])
            )->assertForbidden();

            $this->delete(
                route('admin.subjects.destroy', $subject->id)
            )->assertForbidden();

            $this->get(
                route('admin.school-classes.index')
            )->assertForbidden();

            $this->post(
                route('admin.school-classes.store'),
                $this->classData($year)
            )->assertForbidden();

            $this->delete(
                route('admin.school-classes.destroy', $class->id)
            )->assertForbidden();
        }

        $this->assertDatabaseCount('subjects', 1);
        $this->assertDatabaseCount('school_classes', 1);
    }

    public function test_database_rejects_cross_school_class_relation(): void
    {
        $year = $this->createYear();

        $otherSchool = School::factory()->create();

        $this->expectException(QueryException::class);

        $class = new SchoolClass([
            'grade' => 10,
            'name' => 'A',
            'is_active' => true,
        ]);

        $class->school_id = $otherSchool->id;
        $class->academic_year_id = $year->id;

        $class->save();
    }

    public function test_dashboard_counts_only_active_scoped_master_data(): void
    {
        $year = $this->createYear();
        $oldYear = $this->createYear(2025);

        $this->calendar->activateYear(
            $this->school,
            $year->id
        );

        $this->createSubject();

        $this->createSubject([
            'code' => 'BIN',
            'name' => 'Bahasa Indonesia',
            'is_active' => '0',
        ]);

        $this->createClass($year);

        $this->createClass($year, [
            'name' => 'B',
            'is_active' => '0',
        ]);

        $this->createClass($oldYear);

        $otherSchool = School::factory()->create();

        $otherYear = $this->createYear(2026, $otherSchool);

        $this->createSubject([], $otherSchool);
        $this->createClass($otherYear);

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('masterSummary', [
                'active_subjects' => 1,
                'active_classes' => 1,
            ])
            ->assertSee('Mata Pelajaran Aktif')
            ->assertSee('Kelas Aktif');

        $student = User::factory()
            ->for($this->school)
            ->student()
            ->create();

        $this->actingAs($student)
            ->get(route('student.dashboard'))
            ->assertOk()
            ->assertDontSee('Mata Pelajaran Aktif');
    }

    public function test_class_creation_page_handles_missing_academic_years(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.school-classes.create'))
            ->assertOk()
            ->assertSee('Tahun ajaran belum tersedia')
            ->assertSee('Tambah Tahun Ajaran');
    }
}