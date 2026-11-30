<?php

namespace App\Services\Teachers;

use App\Enums\UserRole;
use App\Models\School;
use App\Models\TeacherAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeacherAssignmentService
{
    public function __construct(
        private readonly TeacherService $teachers
    ) {
    }

    private function resolveReferences(
        School $school,
        User $teacher,
        int $subjectId,
        int $semesterId,
        int $classId
    ): array {
        if (! $teacher->is_active) {
            throw ValidationException::withMessages([
                'assignment' =>
                    'Aktifkan akun Guru terlebih dahulu.',
            ]);
        }

        $subject = $school->subjects()
            ->where('is_active', true)
            ->find($subjectId);

        if (! $subject) {
            throw ValidationException::withMessages([
                'subject_id' =>
                    'Mata pelajaran tidak tersedia atau nonaktif.',
            ]);
        }

        $semester = $school->semesters()
            ->find($semesterId);

        if (! $semester) {
            throw ValidationException::withMessages([
                'semester_id' =>
                    'Semester tidak tersedia.',
            ]);
        }

        $class = $school->schoolClasses()
            ->where(
                'academic_year_id',
                $semester->academic_year_id
            )
            ->where('is_active', true)
            ->find($classId);

        if (! $class) {
            throw ValidationException::withMessages([
                'school_class_id' =>
                    'Kelas harus aktif dan berada pada '
                    .'tahun ajaran semester yang dipilih.',
            ]);
        }

        return [$subject, $semester, $class];
    }

    public function create(
        School $school,
        int $teacherId,
        array $data
    ): TeacherAssignment {
        return DB::transaction(function () use (
            $school,
            $teacherId,
            $data
        ) {
            $lockedSchool = School::query()
                ->lockForUpdate()
                ->findOrFail($school->id);

            $teacher = $this->teachers->teacher(
                $lockedSchool,
                $teacherId
            );

            [$subject, $semester, $class] =
                $this->resolveReferences(
                    $lockedSchool,
                    $teacher,
                    (int) $data['subject_id'],
                    (int) $data['semester_id'],
                    (int) $data['school_class_id']
                );

            $duplicate = $teacher->teachingAssignments()
                ->where('school_id', $lockedSchool->id)
                ->where('subject_id', $subject->id)
                ->where('semester_id', $semester->id)
                ->where('school_class_id', $class->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'assignment' =>
                        'Penugasan sudah tersedia. '
                        .'Aktifkan kembali data lama jika diperlukan.',
                ]);
            }

            $assignment = new TeacherAssignment();

            $assignment->school_id = $lockedSchool->id;
            $assignment->teacher_id = $teacher->id;
            $assignment->subject_id = $subject->id;

            $assignment->academic_year_id =
                $semester->academic_year_id;

            $assignment->semester_id = $semester->id;
            $assignment->school_class_id = $class->id;
            $assignment->is_active = true;

            $assignment->save();

            return $assignment;
        }, 3);
    }

    public function setStatus(
        School $school,
        int $teacherId,
        int $assignmentId,
        bool $active
    ): void {
        DB::transaction(function () use (
            $school,
            $teacherId,
            $assignmentId,
            $active
        ) {
            $lockedSchool = School::query()
                ->lockForUpdate()
                ->findOrFail($school->id);

            $teacher = $this->teachers->teacher(
                $lockedSchool,
                $teacherId
            );

            $assignment = $teacher->teachingAssignments()
                ->where('school_id', $lockedSchool->id)
                ->findOrFail($assignmentId);

            if ($active) {
                $this->resolveReferences(
                    $lockedSchool,
                    $teacher,
                    $assignment->subject_id,
                    $assignment->semester_id,
                    $assignment->school_class_id
                );
            }

            $assignment->is_active = $active;
            $assignment->save();
        }, 3);
    }

    public function effective(User $teacher): Builder
    {
        abort_unless(
            $teacher->isTeacher()
                && $teacher->canAccessSchool(),
            403
        );

        return TeacherAssignment::query()
            ->where('school_id', $teacher->school_id)
            ->where('teacher_id', $teacher->id)
            ->where('is_active', true)

            ->whereHas('teacher', function ($query) {
                $query
                    ->where('role', UserRole::Teacher->value)
                    ->where('is_active', true);
            })

            ->whereHas('school', function ($query) {
                $query->where('is_active', true);
            })

            ->whereHas('subject', function ($query) {
                $query->where('is_active', true);
            })

            ->whereHas('schoolClass', function ($query) {
                $query->where('is_active', true);
            })

            ->whereHas('academicYear', function ($query) {
                $query->where('is_active', true);
            })

            ->whereHas('semester', function ($query) {
                $query->where('is_active', true);
            });
    }

    public function allows(
        User $teacher,
        int $subjectId,
        int $classId,
        int $semesterId
    ): bool {
        return $this->effective($teacher)
            ->where('subject_id', $subjectId)
            ->where('school_class_id', $classId)
            ->where('semester_id', $semesterId)
            ->exists();
    }

    public function summary(User $teacher): array
    {
        $query = $this->effective($teacher);

        return [
            'assignments' => (clone $query)->count(),

            'subjects' => (clone $query)
                ->distinct()
                ->count('subject_id'),

            'classes' => (clone $query)
                ->distinct()
                ->count('school_class_id'),
        ];
    }
}