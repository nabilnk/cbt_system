<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class TeacherPasswordRequest extends FormRequest
{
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
        return [
            'password' => [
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
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' =>
                'Password baru wajib diisi.',

            'password.min' =>
                'Password minimal 12 karakter.',

            'password.confirmed' =>
                'Konfirmasi password tidak sesuai.',
        ];
    }
}