<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class StaffLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge([
                'email' => strtolower(
                    trim($this->input('email'))
                ),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
            ],

            'password' => [
                'required',
                'string',
                'max:72',
            ],

            'remember' => [
                'sometimes',
                'boolean',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'email.required' =>
                'Email wajib diisi.',

            'email.string' =>
                'Email tidak valid.',

            'email.email' =>
                'Format email tidak valid.',

            'email.max' =>
                'Email terlalu panjang.',

            'password.required' =>
                'Password wajib diisi.',

            'password.string' =>
                'Password tidak valid.',

            'password.max' =>
                'Password terlalu panjang.',

            'remember.boolean' =>
                'Pilihan ingat saya tidak valid.',
        ];
    }
}