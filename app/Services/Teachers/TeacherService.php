<?php

namespace App\Services\Teachers;

use App\Enums\UserRole;
use App\Models\School;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Hash;

class TeacherService
{
    public function teacher(
        School $school,
        int $id
    ): User {
        return $school->teachers()->findOrFail($id);
    }

    public function save(
        School $school,
        #[\SensitiveParameter] array $data,
        ?int $id = null
    ): User {
        try {
            return DB::transaction(function () use (
                $school,
                $data,
                $id
            ) {
                $lockedSchool = School::query()
                    ->lockForUpdate()
                    ->findOrFail($school->id);

                $teacher = $id === null
                    ? new User()
                    : $this->teacher($lockedSchool, $id);

                $email = Str::lower(
                    trim($data['email'])
                );

                $duplicate = User::query()
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->when(
                        $id !== null,
                        fn ($query) => $query
                            ->where('id', '!=', $id)
                    )
                    ->exists();

                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'email' =>
                            'Email sudah digunakan oleh akun lain.',
                    ]);
                }

                $active = (bool) $data['is_active'];

                $emailChanged = $teacher->exists
                    && $teacher->email !== $email;

                $deactivated = $teacher->exists
                    && $teacher->is_active
                    && ! $active;

                $teacher->school_id = $lockedSchool->id;
                $teacher->role = UserRole::Teacher;
                $teacher->nisn = null;

                $teacher->name = $data['name'];
                $teacher->email = $email;
                $teacher->is_active = $active;

                if ($emailChanged || ! $teacher->exists) {
                    $teacher->email_verified_at = null;
                }

                if ($id === null) {
                    $teacher->password = Hash::make($data['password']);
                }

                $teacher->save();

                if ($emailChanged || $deactivated) {
                    $this->revokeCredentials($teacher);
                }

                return $teacher;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $email = Str::lower(trim($data['email']));

            if (
                User::query()
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->when(
                        $id !== null,
                        fn ($query) => $query
                            ->where('id', '!=', $id)
                    )
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'email' =>
                        'Email sudah digunakan oleh akun lain.',
                ]);
            }

            throw $exception;
        }
    }

    public function resetPassword(
        School $school,
        int $id,
        #[\SensitiveParameter] string $password
    ): void {
        DB::transaction(function () use (
            $school,
            $id,
            $password
        ) {
            $lockedSchool = School::query()
                ->lockForUpdate()
                ->findOrFail($school->id);

            $teacher = $this->teacher(
                $lockedSchool,
                $id
            );

            $teacher->password = Hash::make($password);
            $teacher->save();

            $this->revokeCredentials($teacher);
        }, 3);
    }

    private function revokeCredentials(User $teacher): void
    {
        $teacher->setRememberToken(
            Str::random(60)
        );

        $teacher->save();

        DB::table('sessions')
            ->where('user_id', $teacher->id)
            ->delete();
    }

    public function summary(School $school): array
    {
        return [
            'total' => $school->teachers()->count(),

            'active' => $school->teachers()
                ->where('is_active', true)
                ->count(),
        ];
    }
}