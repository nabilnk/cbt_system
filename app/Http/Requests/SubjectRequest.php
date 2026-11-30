<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubjectRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $code = $this->input('code');

        if (is_string($code)) {
            $this->merge([
                'code' => strtoupper(trim($code)),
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
        return [
            'code' => [
                'required',
                'string',
                'max:30',
                'regex:/\A[A-Z0-9][A-Z0-9_-]*\z/',
            ],

            'name' => [
                'required',
                'string',
                'max:150',
            ],

            'is_active' => [
                'required',
                'boolean',
            ],

            'school_id' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' =>
                'Kode mata pelajaran wajib diisi.',

            'code.regex' =>
                'Kode hanya boleh berisi huruf, angka, '
                .'tanda hubung, dan underscore.',

            'code.max' =>
                'Kode maksimal 30 karakter.',

            'name.required' =>
                'Nama mata pelajaran wajib diisi.',

            'name.max' =>
                'Nama mata pelajaran maksimal 150 karakter.',

            'is_active.required' =>
                'Status wajib dipilih.',

            'is_active.boolean' =>
                'Status tidak valid.',
        ];
    }
}