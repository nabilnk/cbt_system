<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class TeacherRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge([
                'email' => Str::lower(trim($email)),
            ]);
        }
    }

    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->school !== null
            && $user->can(
                'manageMasterData',
                $user->school
            );
    }

    public function rules(): array
    {
        $creating = $this->routeIs(
            'admin.teachers.store'
        );

        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'required',
                'string',
                'email',
                'max:255',
            ],

            'is_active' => [
                'required',
                'boolean',
            ],

            'password' => $creating
                ? [
                    'required',
                    'string',
                    'min:12',
                    'confirmed',
                    function (
                        string $attribute,
                        mixed $value,
                        Closure $fail
                    ): void {
                        if (
                            is_string($value)
                            && strlen($value) > 72
                        ) {
                            $fail(
                                'Password maksimal 72 byte.'
                            );
                        }
                    },
                ]
                : ['prohibited'],

            'role' => ['prohibited'],
            'school_id' => ['prohibited'],
            'nisn' => ['prohibited'],
            'remember_token' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' =>
                'Nama Guru wajib diisi.',

            'email.required' =>
                'Email Guru wajib diisi.',

            'email.email' =>
                'Format email tidak valid.',

            'password.required' =>
                'Password wajib diisi.',

            'password.min' =>
                'Password minimal 12 karakter.',

            'password.confirmed' =>
                'Konfirmasi password tidak sesuai.',

            'password.prohibited' =>
                'Gunakan fitur Reset Password untuk mengubah password.',

            'is_active.boolean' =>
                'Status akun tidak valid.',
        ];
    }
}