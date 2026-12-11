<?php

namespace App\Services\Students;

use App\Enums\UserRole;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\StudentEnrollment;
use App\Models\User;
use App\Services\Schools\LicenseService;
use App\Services\Teachers\TeacherAssignmentService;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StudentService
{
    public function __construct(
        private readonly LicenseService $licenses
    ) {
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

    public function student(
        School $school,
        int $id
    ): User {
        return $school->students()->findOrFail($id);
    }

    public function ensureCapacity(
        School $school,
        int $requested
    ): void {
        $summary = $this->licenses->summary($school);

        if (
            ! $school->is_active
            || $summary['status'] !== 'active'
        ) {
            throw ValidationException::withMessages([
                'license' =>
                    'Lisensi sekolah belum aktif atau sudah kedaluwarsa.',
            ]);
        }

        if ($requested > $summary['available_slots']) {
            throw ValidationException::withMessages([
                'quota' =>
                    'Kuota siswa tidak mencukupi. Sisa kuota: '
                    .$summary['available_slots'].'.',
            ]);
        }
    }

    public function activeClasses(School $school): Builder
    {
        return SchoolClass::query()
            ->where('school_id', $school->id)
            ->where('is_active', true)
            ->whereHas('academicYear', function ($query) {
                $query->where('is_active', true);
            });
    }

    private function resolveClass(
        School $school,
        int $classId
    ): SchoolClass {
        $class = $this->activeClasses($school)
            ->find($classId);

        if (! $class) {
            throw ValidationException::withMessages([
                'school_class_id' =>
                    'Kelas harus aktif dan berada pada tahun ajaran aktif.',
            ]);
        }

        return $class;
    }

    private function ensureUniqueNisn(
        School $school,
        string $nisn,
        ?int $except = null
    ): void {
        $exists = $school->users()
            ->where('nisn', $nisn)
            ->when(
                $except !== null,
                fn ($query) => $query->where('id', '!=', $except)
            )
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'nisn' => 'NISN sudah digunakan di sekolah ini.',
            ]);
        }
    }

    public function create(
        School $school,
        #[\SensitiveParameter] array $data
    ): User {
        return $this->mutate(
            $school,
            function (School $school) use ($data) {
                $this->ensureCapacity($school, 1);

                $class = $this->resolveClass(
                    $school,
                    (int) $data['school_class_id']
                );

                $this->ensureUniqueNisn(
                    $school,
                    $data['nisn']
                );

                $student = new User();

                $student->school_id = $school->id;
                $student->role = UserRole::Student;
                $student->email = null;

                $student->nisn = $data['nisn'];
                $student->participant_number = $this->participantNumber($school, $data['participant_number'] ?? null);
                $student->name = $data['name'];
                $student->gender = $data['gender'];

                $student->password = Hash::make(
                    $data['password']
                );

                $student->is_active = (bool) $data['is_active'];

                $student->save();

                $this->placeWithinTransaction(
                    $school,
                    $student,
                    $class
                );

                return $student;
            }
        );
    }

    private function participantNumber(School $school, ?string $number, ?int $except = null): ?string
    {
        if ($number === null) {
            return null;
        }
        $number = strtoupper(trim($number));
        if (!preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,39}\z/', $number)) {
            throw ValidationException::withMessages(['participant_number' => 'Nomor peserta tidak valid.']);
        }
        if ($school->users()->where('participant_number', $number)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))->exists()) {
            throw ValidationException::withMessages(['participant_number' => 'Nomor peserta sudah digunakan di sekolah ini.']);
        }
        return $number;
    }

    public function createIndependent(School $school, array $input): array
    {
        $data = \Illuminate\Support\Facades\Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'participant_number' => ['required', 'string', 'max:40'],
        ])->validate();

        return $this->mutate($school, function (School $school) use ($data) {
            $this->ensureCapacity($school, 1);
            $password = Str::password(20);
            $student = new User();
            $student->school_id = $school->id;
            $student->role = UserRole::Student;
            $student->participant_number = $this->participantNumber($school, $data['participant_number']);
            $student->name = $data['name'];
            $student->password = Hash::make($password);
            $student->is_active = true;
            $student->save();
            return compact('student', 'password');
        });
    }

    public function update(
        School $school,
        int $id,
        array $data
    ): User {
        return $this->mutate(
            $school,
            function (School $school) use ($id, $data) {
                $student = $this->student($school, $id);

                if ($student->nisn !== null) {
                    $this->ensureUniqueNisn($school, $data['nisn'], $student->id);
                }
                $number = array_key_exists('participant_number', $data)
                    ? $this->participantNumber($school, $data['participant_number'], $student->id)
                    : $student->participant_number;

                $revoke = $student->nisn !== ($data['nisn'] ?? null) || $student->participant_number !== $number
                    || ($student->is_active && ! (bool) $data['is_active']);

                $student->nisn = $data['nisn'] ?? null;
                $student->participant_number = $number;
                $student->name = $data['name'];
                $student->gender = $data['gender'] ?? null;
                $student->is_active = (bool) $data['is_active'];

                $student->save();

                if ($revoke) {
                    $this->revokeSessions($student);
                }

                return $student;
            }
        );
    }

    public function resetPassword(
        School $school,
        int $id,
        #[\SensitiveParameter] string $password
    ): void {
        $this->mutate(
            $school,
            function (School $school) use ($id, $password) {
                $student = $this->student($school, $id);

                $student->password = Hash::make($password);
                $student->save();

                $this->revokeSessions($student);
            }
        );
    }

    private function revokeSessions(User $student): void
    {
        $student->setRememberToken(Str::random(60));
        $student->save();

        DB::table('sessions')
            ->where('user_id', $student->id)
            ->delete();
    }

    public function place(
        School $school,
        int $studentId,
        int $classId
    ): StudentEnrollment {
        return $this->mutate(
            $school,
            function (School $school) use ($studentId, $classId) {
                $student = $this->student(
                    $school,
                    $studentId
                );
                if ($student->nisn === null && $student->participant_number !== null) {
                    throw ValidationException::withMessages(['school_class_id' => 'Gunakan daftar peserta sesi untuk akun independen.']);
                }

                $class = $this->resolveClass(
                    $school,
                    $classId
                );

                return $this->placeWithinTransaction(
                    $school,
                    $student,
                    $class
                );
            }
        );
    }

    private function placeWithinTransaction(
        School $school,
        User $student,
        SchoolClass $class
    ): StudentEnrollment {
        $current = $student->enrollments()
            ->where('school_id', $school->id)
            ->where(
                'academic_year_id',
                $class->academic_year_id
            )
            ->where('current_slot', 1)
            ->first();

        if (
            $current
            && (int) $current->school_class_id === (int) $class->id
        ) {
            return $current;
        }

        $now = now();

        if ($current) {
            $current->current_slot = null;
            $current->ended_at = $now;
            $current->save();
        }

        $enrollment = new StudentEnrollment();

        $enrollment->school_id = $school->id;
        $enrollment->student_id = $student->id;

        $enrollment->academic_year_id =
            $class->academic_year_id;

        $enrollment->school_class_id = $class->id;

        $enrollment->current_slot = 1;
        $enrollment->started_at = $now;

        $enrollment->save();

        return $enrollment;
    }

    public function currentEnrollment(
        User $student
    ): ?StudentEnrollment {
        return $student->enrollments()
            ->where('school_id', $student->school_id)
            ->where('current_slot', 1)
            ->whereHas('academicYear', function ($query) {
                $query->where('is_active', true);
            })
            ->with(['schoolClass', 'academicYear'])
            ->first();
    }

    public function teacherRoster(
        User $teacher
    ): Builder {
        $assignments = app(TeacherAssignmentService::class)
            ->effective($teacher)
            ->select('school_class_id');

        return User::query()
            ->where('school_id', $teacher->school_id)
            ->where('role', UserRole::Student->value)
            ->where('is_active', true)
            ->whereHas('enrollments', function ($query) use (
                $assignments
            ) {
                $query
                    ->where('current_slot', 1)
                    ->whereIn('school_class_id', $assignments);
            });
    }

    public function summary(School $school): array
    {
        return [
            'total' => $school->students()->count(),

            'active' => $school->students()
                ->where('is_active', true)
                ->count(),
        ];
    }
}
