<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSchoolSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->school !== null
            && $user->can('update', $user->school);
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'app_name' => [
                'required',
                'string',
                'max:80',
            ],

            'logo' => [
                'nullable',
                'image',
                'mimes:png,jpg,jpeg,webp',
                'max:2048',
                'dimensions:max_width=2000,max_height=2000',
                'prohibited_if:remove_logo,1',
            ],

            'remove_logo' => [
                'sometimes',
                'boolean',
            ],

            'school_id' => ['prohibited'],
            'code' => ['prohibited'],
            'timezone' => ['prohibited'],
            'is_active' => ['prohibited'],
            'expires_on' => ['prohibited'],
            'student_limit' => ['prohibited'],
            'logo_path' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' =>
                'Nama sekolah wajib diisi.',

            'name.max' =>
                'Nama sekolah maksimal 255 karakter.',

            'app_name.required' =>
                'Nama aplikasi wajib diisi.',

            'app_name.max' =>
                'Nama aplikasi maksimal 80 karakter.',

            'logo.image' =>
                'Logo harus berupa gambar yang valid.',

            'logo.mimes' =>
                'Format logo harus PNG, JPG, JPEG, atau WebP.',

            'logo.max' =>
                'Ukuran logo maksimal 2 MB.',

            'logo.dimensions' =>
                'Dimensi logo maksimal 2000 × 2000 piksel.',

            'logo.prohibited_if' =>
                'Pilih mengganti atau menghapus logo, bukan keduanya.',

            'prohibited' =>
                'Pengaturan tersebut tidak dapat diubah melalui portal ini.',
        ];
    }
}