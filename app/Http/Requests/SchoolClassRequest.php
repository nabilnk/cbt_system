<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class SchoolClassRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $name = $this->input('name');

        if (is_string($name)) {
            $this->merge([
                'name' => strtoupper(Str::squish($name)),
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
            'academic_year_id' => $this->routeIs(
                'admin.school-classes.update'
            )
                ? ['prohibited']
                : ['required', 'integer', 'min:1'],

            'grade' => [
                'required',
                'integer',
                'between:1,12',
            ],

            'name' => [
                'required',
                'string',
                'max:40',
                'regex:/\A[A-Z0-9][A-Z0-9 .\/-]*\z/',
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
            'academic_year_id.required' =>
                'Tahun ajaran wajib dipilih.',

            'academic_year_id.prohibited' =>
                'Tahun ajaran kelas tidak dapat dipindahkan.',

            'grade.required' =>
                'Tingkat kelas wajib dipilih.',

            'grade.between' =>
                'Tingkat kelas harus antara 1 sampai 12.',

            'name.required' =>
                'Nama rombongan belajar wajib diisi.',

            'name.max' =>
                'Nama rombongan belajar maksimal 40 karakter.',

            'name.regex' =>
                'Gunakan huruf, angka, spasi, titik, '
                .'garis miring, atau tanda hubung.',

            'is_active.boolean' =>
                'Status tidak valid.',
        ];
    }
}