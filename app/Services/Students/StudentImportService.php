<?php

namespace App\Services\Students;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use App\Enums\UserRole;

class StudentImportService
{
    public function __construct(
        private readonly StudentService $students,
        private readonly StudentWorkbookService $workbooks
    ) {
    }

    private function key(string $token): string
    {
        return 'cbt:student-import:' . $token;
    }

    public function preview(
        School $school,
        User $admin,
        string $sessionId,
        string $path
    ): array {
        $rows = $this->workbooks->read($path);

        $year = $school->academicYears()
            ->where('is_active', true)
            ->first();

        $classes = $this->students
            ->activeClasses($school)
            ->get()
            ->keyBy(fn($class) => $class->displayName());

        $existingNisns = $school->users()
            ->whereIn('nisn', array_column($rows, 'nisn'))
            ->pluck('nisn')
            ->all();

        $seen = [];
        $globalErrors = [];

        foreach ($rows as &$row) {
            $validator = Validator::make($row, [
                'nisn' => [
                    'required',
                    'string',
                    'regex:/\A[0-9]{10}\z/',
                ],
                'name' => ['required', 'string', 'max:255'],
                'gender' => ['required', 'in:L,P'],
                'class_name' => ['required', 'string', 'max:45'],
            ], [
                'nisn.regex' => 'NISN harus 10 digit.',
                'nisn.required' => 'NISN wajib diisi.',
                'name.required' => 'Nama wajib diisi.',
                'gender.in' => 'Jenis kelamin harus L atau P.',
            ]);

            $row['errors'] = array_merge(
                $row['errors'],
                $validator->errors()->all()
            );
            $nisn = $row['nisn'];

            if (preg_match('/\A[0-9]{10}\z/', $nisn) === 1) {
                if (in_array($nisn, $existingNisns, true)) {
                    $row['errors'][] = 'NISN sudah terdaftar.';
                }

                if (isset($seen[$nisn])) {
                    $row['errors'][] =
                        'NISN duplikat pada baris ' . $seen[$nisn] . '.';
                } else {
                    $seen[$nisn] = $row['row'];
                }
            }

            $class = $classes->get(
                Str::squish($row['class_name'])
            );

            if (!$class) {
                $row['errors'][] =
                    'Kelas tidak ditemukan pada tahun ajaran aktif.';
            }

            $row['school_class_id'] = $class?->id;
        }

        unset($row);

        if (!$year) {
            $globalErrors[] = 'Belum ada tahun ajaran aktif.';
        }

        try {
            $this->students->ensureCapacity(
                $school,
                count($rows)
            );
        } catch (ValidationException $exception) {
            $globalErrors = array_merge(
                $globalErrors,
                collect($exception->errors())
                    ->flatten()
                    ->all()
            );
        }

        $valid = $globalErrors === []
            && collect($rows)->every(
                fn($row) => $row['errors'] === []
            );

        $token = null;

        if ($valid) {
            $token = (string) Str::uuid();

            $payload = [
                'school_id' => $school->id,
                'admin_id' => $admin->id,
                'session_id' => $sessionId,
                'academic_year_id' => $year->id,
                'rows' => $rows,
            ];

            $stored = Cache::put(
                $this->key($token),
                Crypt::encryptString(
                    json_encode($payload, JSON_THROW_ON_ERROR)
                ),
                now()->addMinutes(15)
            );

            if (!$stored) {
                throw ValidationException::withMessages([
                    'file' => 'Preview gagal disimpan. Silakan ulangi.',
                ]);
            }
        }

        return [
            'rows' => $rows,
            'globalErrors' => $globalErrors,
            'token' => $token,
            'valid' => $valid,
            'yearLabel' => $year?->label,
        ];
    }

    public function commit(
        School $school,
        User $admin,
        string $sessionId,
        string $token
    ): string {
        $encrypted = Cache::get(
            $this->key($token)
        );

        if (!is_string($encrypted)) {
            throw ValidationException::withMessages([
                'token' =>
                    'Preview telah kedaluwarsa atau sudah digunakan.',
            ]);
        }

        try {
            $payload = json_decode(
                Crypt::decryptString($encrypted),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'token' => 'Preview tidak valid.',
            ]);
        }

        abort_unless(
            (int) $payload['school_id'] === (int) $school->id
            && (int) $payload['admin_id'] === (int) $admin->id
            && $payload['session_id'] === $sessionId,
            403
        );

        $contents = DB::transaction(
            function () use ($school, $admin, $token, $payload) {
                $lockedSchool = School::query()
                    ->lockForUpdate()
                    ->findOrFail($school->id);

                abort_unless(
                    $lockedSchool->is_active
                    && $lockedSchool->users()
                        ->where('id', $admin->id)
                        ->where('role', UserRole::Admin->value)
                        ->where('is_active', true)
                        ->exists(),
                    403,
                    'Administrator tidak lagi memiliki hak akses.'
                );

                if (
                    DB::table('student_imports')
                        ->where('token', $token)
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'token' => 'Import ini sudah pernah diproses.',
                    ]);
                }

                $activeYearId = $lockedSchool->academicYears()
                    ->where('is_active', true)
                    ->value('id');

                if (
                    (int) $activeYearId
                    !== (int) $payload['academic_year_id']
                ) {
                    throw ValidationException::withMessages([
                        'token' =>
                            'Tahun ajaran aktif telah berubah. '
                            . 'Upload ulang file Excel.',
                    ]);
                }

                $rows = $payload['rows'];

                $this->students->ensureCapacity(
                    $lockedSchool,
                    count($rows)
                );

                $credentials = [];

                foreach ($rows as $row) {
                    $class = $this->students
                        ->activeClasses($lockedSchool)
                        ->find($row['school_class_id']);

                    if (
                        !$class
                        || $class->displayName()
                        !== Str::squish($row['class_name'])
                    ) {
                        throw ValidationException::withMessages([
                            'file' =>
                                'Data kelas berubah setelah preview. '
                                . 'Upload ulang file Excel.',
                        ]);
                    }

                    $password = Str::password(20);

                    $student = $this->students->create(
                        $lockedSchool,
                        [
                            'nisn' => $row['nisn'],
                            'name' => $row['name'],
                            'gender' => $row['gender'],
                            'school_class_id' => $class->id,
                            'password' => $password,
                            'is_active' => true,
                        ]
                    );

                    $credentials[] = [
                        $student->nisn,
                        $student->name,
                        $class->displayName(),
                        $password,
                    ];
                }

                $workbook = $this->workbooks
                    ->credentials($credentials);

                DB::table('student_imports')->insert([
                    'school_id' => $lockedSchool->id,
                    'admin_id' => $admin->id,
                    'token' => $token,
                    'student_count' => count($rows),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                return $workbook;
            },
            3
        );

        Cache::forget($this->key($token));

        return $contents;
    }
}