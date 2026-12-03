<?php

namespace App\Services\Academic;

use App\Models\School;
use App\Models\SchoolClass;
use App\Models\Subject;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MasterCatalogService
{
    private function mutate(
        School $school,
        Closure $callback
    ): mixed {
        return DB::transaction(function () use ($school, $callback) {
            $lockedSchool = School::query()
                ->lockForUpdate()
                ->findOrFail($school->id);

            return $callback($lockedSchool);
        }, 3);
    }

    public function subject(
        School $school,
        int $id
    ): Subject {
        return $school->subjects()->findOrFail($id);
    }

    public function schoolClass(
        School $school,
        int $id
    ): SchoolClass {
        return $school->schoolClasses()->findOrFail($id);
    }

    public function saveSubject(
        School $school,
        array $data,
        ?int $id = null
    ): Subject {
        return $this->mutate(
            $school,
            function (School $school) use ($data, $id) {
                $subject = $id === null
                    ? new Subject()
                    : $this->subject($school, $id);

                $code = strtoupper(trim($data['code']));

                $duplicate = $school->subjects()
                    ->where('code', $code)
                    ->when(
                        $id !== null,
                        fn($query) => $query
                            ->where('id', '!=', $id)
                    )
                    ->exists();

                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'code' =>
                            'Kode mata pelajaran sudah digunakan.',
                    ]);
                }

                $subject->school_id = $school->id;

                $subject->fill([
                    'code' => $code,
                    'name' => $data['name'],
                    'is_active' => (bool) $data['is_active'],
                ]);

                $subject->save();

                return $subject;
            }
        );
    }

    public function deleteSubject(
        School $school,
        int $id
    ): void {
        $this->mutate(
            $school,
            function (School $school) use ($id) {
                $subject = $this->subject($school, $id);

                if ($subject->is_active) {
                    throw ValidationException::withMessages([
                        'subject' =>
                            'Nonaktifkan mata pelajaran '
                            . 'sebelum menghapusnya.',
                    ]);
                }

                if ($subject->teacherAssignments()->exists()) {
                    throw ValidationException::withMessages([
                        'subject' =>
                            'Mata pelajaran yang memiliki penugasan '
                            . 'guru tidak dapat dihapus.',
                    ]);
                }

                if (
                    $subject->questions()->exists()
                    || $subject->questionStimuli()->exists()
                ) {
                    throw ValidationException::withMessages([
                        'subject' =>
                            'Mata pelajaran yang memiliki Bank Soal '
                            . 'atau stimulus tidak dapat dihapus.',
                    ]);
                }

                $subject->delete();
            }
        );
    }

    public function saveSchoolClass(
        School $school,
        array $data,
        ?int $id = null
    ): SchoolClass {
        return $this->mutate(
            $school,
            function (School $school) use ($data, $id) {
                $class = $id === null
                    ? new SchoolClass()
                    : $this->schoolClass($school, $id);

                $yearId = $id === null
                    ? (int) $data['academic_year_id']
                    : $class->academic_year_id;

                $year = $school->academicYears()
                    ->find($yearId);

                if (!$year) {
                    throw ValidationException::withMessages([
                        'academic_year_id' =>
                            'Tahun ajaran tidak tersedia.',
                    ]);
                }

                $grade = (int) $data['grade'];

                $name = strtoupper(
                    Str::squish($data['name'])
                );

                $duplicate = $school->schoolClasses()
                    ->where('academic_year_id', $year->id)
                    ->where('grade', $grade)
                    ->where('name', $name)
                    ->when(
                        $id !== null,
                        fn($query) => $query
                            ->where('id', '!=', $id)
                    )
                    ->exists();

                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'name' =>
                            'Kelas tersebut sudah tersedia '
                            . 'pada tahun ajaran ini.',
                    ]);
                }

                $class->school_id = $school->id;
                $class->academic_year_id = $year->id;

                $class->fill([
                    'grade' => $grade,
                    'name' => $name,
                    'is_active' => (bool) $data['is_active'],
                ]);

                $class->save();

                return $class;
            }
        );
    }

    public function deleteSchoolClass(
        School $school,
        int $id
    ): void {
        $this->mutate(
            $school,
            function (School $school) use ($id) {
                $class = $this->schoolClass($school, $id);

                if ($class->is_active) {
                    throw ValidationException::withMessages([
                        'school_class' =>
                            'Nonaktifkan kelas sebelum menghapusnya.',
                    ]);
                }

                if ($class->teacherAssignments()->exists()) {
                    throw ValidationException::withMessages([
                        'school_class' =>
                            'Kelas yang memiliki penugasan '
                            . 'guru tidak dapat dihapus.',
                    ]);
                }

                if ($class->studentEnrollments()->exists()) {
                    throw ValidationException::withMessages([
                        'school_class' =>
                            'Kelas yang memiliki riwayat siswa tidak dapat dihapus.',
                    ]);
                }

                $class->delete();
            }
        );
    }

    public function summary(
        School $school,
        ?int $activeYearId
    ): array {
        return [
            'active_subjects' => $school->subjects()
                ->where('is_active', true)
                ->count(),

            'active_classes' => $activeYearId === null
                ? 0
                : $school->schoolClasses()
                    ->where('academic_year_id', $activeYearId)
                    ->where('is_active', true)
                    ->count(),
        ];
    }
}