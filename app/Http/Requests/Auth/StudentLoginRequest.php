<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class StudentLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nisn' => [
                'required',
                'string',
                'regex:/^[0-9]{10}$/',
            ],

            'password' => [
                'required',
                'string',
                'max:72',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'nisn.required' =>
                'NISN wajib diisi.',

            'nisn.string' =>
                'NISN tidak valid.',

            'nisn.regex' =>
                'NISN harus terdiri dari 10 digit angka.',

            'password.required' =>
                'Password wajib diisi.',

            'password.string' =>
                'Password tidak valid.',

            'password.max' =>
                'Password terlalu panjang.',
        ];
    }
}