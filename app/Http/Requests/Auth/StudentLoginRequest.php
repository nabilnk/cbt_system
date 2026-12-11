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
            'identity_type' => ['sometimes', 'in:nisn,participant_number'],
            'participant_number' => $this->input('identity_type') === 'participant_number'
                ? ['required', 'string', 'regex:/\A[A-Za-z0-9][A-Za-z0-9_-]{0,39}\z/']
                : ['missing'],
            'nisn' => [
                ...($this->input('identity_type') === 'participant_number'
                    ? ['missing'] : ['required', 'string', 'regex:/\A[0-9]{10}\z/']),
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
            'participant_number.required' => 'Nomor peserta wajib diisi.',
            'participant_number.regex' => 'Gunakan huruf, angka, tanda hubung atau garis bawah pada nomor peserta.',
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
