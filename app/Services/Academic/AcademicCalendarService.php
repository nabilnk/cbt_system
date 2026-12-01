<?php

namespace App\Services\Academic;

use App\Models\AcademicYear;
use App\Models\School;
use App\Models\Semester;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcademicCalendarService
{
    public function year(
        School $school,
        int $yearId
    ): AcademicYear {
        return $school->academicYears()
            ->findOrFail($yearId);
    }

    public function semester(
        School $school,
        AcademicYear $year,
        int $semesterId
    ): Semester {
        return $school->semesters()
            ->where('academic_year_id', $year->id)
            ->findOrFail($semesterId);
    }

    public function current(School $school): array
    {
        $year = $school->academicYears()
            ->where('is_active', true)
            ->first();

        $semester = $year
            ? $school->semesters()
                ->where('academic_year_id', $year->id)
                ->where('is_active', true)
                ->first()
            : null;

        return [
            'year' => $year,
            'semester' => $semester,
        ];
    }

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

    public function saveYear(
        School $school,
        array $data,
        ?int $yearId = null
    ): AcademicYear {
        return $this->mutate(
            $school,
            function (School $school) use ($data, $yearId) {
                $year = $yearId === null
                    ? new AcademicYear()
                    : $this->year($school, $yearId);

                $start = $data['starts_on'];
                $end = $data['ends_on'];

                $startYear = (int) substr($start, 0, 4);
                $endYear = (int) substr($end, 0, 4);

                if (
                    $startYear < 1000
                    || $startYear > 9998
                    || $endYear !== $startYear + 1
                ) {
                    throw ValidationException::withMessages([
                        'ends_on' =>
                            'Tahun ajaran harus berakhir '
                            . 'pada tahun kalender berikutnya.',
                    ]);
                }

                $label = $startYear . '/' . $endYear;

                $existing = $school->academicYears()
                    ->when(
                        $yearId !== null,
                        fn($query) => $query
                            ->where('id', '!=', $yearId)
                    );

                if (
                    (clone $existing)
                        ->where('label', $label)
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'starts_on' =>
                            'Tahun ajaran tersebut sudah tersedia.',
                    ]);
                }

                if (
                    (clone $existing)
                        ->where('starts_on', '<=', $end)
                        ->where('ends_on', '>=', $start)
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'starts_on' =>
                            'Rentang tahun ajaran bertumpang '
                            . 'tindih dengan periode lain.',
                    ]);
                }

                if (
                    $year->exists
                    && $year->semesters()
                        ->where(function ($query) use ($start, $end) {
                            $query
                                ->where('starts_on', '<', $start)
                                ->orWhere('ends_on', '>', $end);
                        })
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'ends_on' =>
                            'Rentang baru tidak mencakup '
                            . 'seluruh semester yang sudah ada.',
                    ]);
                }

                $year->school_id = $school->id;

                $year->fill([
                    'label' => $label,
                    'starts_on' => $start,
                    'ends_on' => $end,
                ]);

                $year->save();

                return $year;
            }
        );
    }

    public function activateYear(
        School $school,
        int $yearId
    ): void {
        $this->mutate(
            $school,
            function (School $school) use ($yearId) {
                $year = $this->year($school, $yearId);

                if ($year->is_active) {
                    return;
                }

                $school->semesters()
                    ->where('is_active', true)
                    ->update(['is_active' => false]);

                $school->academicYears()
                    ->where('is_active', true)
                    ->update(['is_active' => false]);

                $year->is_active = true;
                $year->save();
            }
        );
    }

    public function deleteYear(
        School $school,
        int $yearId
    ): void {
        $this->mutate(
            $school,
            function (School $school) use ($yearId) {
                $year = $this->year($school, $yearId);

                if ($year->is_active) {
                    throw ValidationException::withMessages([
                        'academic_year' =>
                            'Tahun ajaran aktif tidak dapat dihapus.',
                    ]);
                }

                if ($year->semesters()->exists()) {
                    throw ValidationException::withMessages([
                        'academic_year' =>
                            'Hapus semester terlebih dahulu '
                            . 'sebelum menghapus tahun ajaran.',
                    ]);
                }

                if ($year->schoolClasses()->exists()) {
                    throw ValidationException::withMessages([
                        'academic_year' =>
                            'Tahun ajaran yang masih memiliki kelas '
                            . 'tidak dapat dihapus.',
                    ]);
                }

                if ($year->studentEnrollments()->exists()) {
                    throw ValidationException::withMessages([
                        'academic_year' =>
                            'Tahun ajaran yang memiliki riwayat siswa '
                            . 'tidak dapat dihapus.',
                    ]);
                }

                $year->delete();
            }
        );
    }

    public function saveSemester(
        School $school,
        int $yearId,
        array $data,
        ?int $semesterId = null
    ): Semester {
        return $this->mutate(
            $school,
            function (School $school) use ($yearId, $data, $semesterId) {
                $year = $this->year($school, $yearId);

                $semester = $semesterId === null
                    ? new Semester()
                    : $this->semester(
                        $school,
                        $year,
                        $semesterId
                    );

                $number = (int) $data['number'];
                $start = $data['starts_on'];
                $end = $data['ends_on'];

                if (
                    $start < $year->starts_on->toDateString()
                    || $end > $year->ends_on->toDateString()
                ) {
                    throw ValidationException::withMessages([
                        'starts_on' =>
                            'Tanggal semester harus berada '
                            . 'dalam rentang tahun ajaran.',
                    ]);
                }

                $others = $year->semesters()
                    ->where('school_id', $school->id)
                    ->when(
                        $semesterId !== null,
                        fn($query) => $query
                            ->where('id', '!=', $semesterId)
                    )
                    ->get();

                foreach ($others as $other) {
                    if ($other->number === $number) {
                        throw ValidationException::withMessages([
                            'number' =>
                                'Jenis semester tersebut sudah tersedia.',
                        ]);
                    }

                    $otherStart = $other->starts_on
                        ->toDateString();

                    $otherEnd = $other->ends_on
                        ->toDateString();

                    $invalidOrder = $number === 1
                        ? $end >= $otherStart
                        : $start <= $otherEnd;

                    if ($invalidOrder) {
                        throw ValidationException::withMessages([
                            'starts_on' =>
                                'Semester Ganjil harus sebelum Genap '
                                . 'dan tidak boleh bertumpang tindih.',
                        ]);
                    }
                }

                $semester->school_id = $school->id;
                $semester->academic_year_id = $year->id;

                $semester->fill([
                    'number' => $number,
                    'starts_on' => $start,
                    'ends_on' => $end,
                ]);

                $semester->save();

                return $semester;
            }
        );
    }

    public function activateSemester(
        School $school,
        int $yearId,
        int $semesterId
    ): void {
        $this->mutate(
            $school,
            function (School $school) use ($yearId, $semesterId) {
                $year = $this->year($school, $yearId);

                $semester = $this->semester(
                    $school,
                    $year,
                    $semesterId
                );

                if (!$year->is_active) {
                    throw ValidationException::withMessages([
                        'semester' =>
                            'Aktifkan tahun ajaran terlebih dahulu.',
                    ]);
                }

                $school->semesters()
                    ->where('is_active', true)
                    ->where('id', '!=', $semester->id)
                    ->update(['is_active' => false]);

                $semester->is_active = true;
                $semester->save();
            }
        );
    }

    public function deleteSemester(
        School $school,
        int $yearId,
        int $semesterId
    ): void {
        $this->mutate(
            $school,
            function (School $school) use ($yearId, $semesterId) {
                $year = $this->year($school, $yearId);

                $semester = $this->semester(
                    $school,
                    $year,
                    $semesterId
                );

                if ($semester->is_active) {
                    throw ValidationException::withMessages([
                        'semester' =>
                            'Semester aktif tidak dapat dihapus.',
                    ]);
                }

                if ($semester->teacherAssignments()->exists()) {
                    throw ValidationException::withMessages([
                        'semester' =>
                            'Semester yang memiliki penugasan '
                            . 'guru tidak dapat dihapus.',
                    ]);
                }

                $semester->delete();
            }
        );
    }
}