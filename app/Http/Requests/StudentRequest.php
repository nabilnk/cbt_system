<?php

namespace App\Http\Requests;

use Closure;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

class StudentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('gender'))) {
            $this->merge([
                'gender' => strtoupper(
                    trim($this->input('gender'))
                ),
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

    private function passwordRules(): array
    {
        return [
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
                    $fail('Password maksimal 72 byte.');
                }
            },
        ];
    }

    public function rules(): array
    {
        $protected = [
            'school_id' => ['prohibited'],
            'role' => ['prohibited'],
            'email' => ['prohibited'],
            'academic_year_id' => ['prohibited'],
            'remember_token' => ['prohibited'],
        ];

        if ($this->routeIs('admin.students.password')) {
            return array_merge($protected, [
                'password' => $this->passwordRules(),
            ]);
        }

        if ($this->routeIs('admin.students.enrollment')) {
            return array_merge($protected, [
                'school_class_id' => [
                    'required',
                    'integer',
                    'min:1',
                ],
            ]);
        }

        $creating = $this->routeIs('admin.students.store');
        $independent = $creating
            ? $this->input('account_context') === 'independent'
            : User::query()->where('school_id', $this->user()->school_id)
                ->whereKey($this->route('student'))->whereNull('nisn')->whereNotNull('participant_number')->exists();

        return array_merge($protected, [
            'account_context' => $creating ? ['sometimes','in:academic,independent'] : ['missing'],
            'participant_number' => [$independent ? 'required' : 'nullable', 'string', 'max:40'],
            'nisn' => $independent ? ['missing'] : [
                'required',
                'string',
                'regex:/\A[0-9]{10}\z/',
            ],

            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'gender' => $independent ? ['missing'] : [
                'required',
                'in:L,P',
            ],

            'is_active' => $creating && $independent ? ['missing'] : [
                'required',
                'boolean',
            ],

            'school_class_id' => $creating && !$independent
                ? ['required', 'integer', 'min:1']
                : ['prohibited'],

            'password' => $creating && !$independent
                ? $this->passwordRules()
                : ['prohibited'],
        ]);
    }

    public function messages(): array
    {
        return [
            'nisn.required' => 'NISN wajib diisi.',

            'nisn.regex' => 'NISN harus terdiri dari 10 digit angka.',

            'name.required' => 'Nama siswa wajib diisi.',

            'gender.in' => 'Pilih jenis kelamin yang valid.',

            'school_class_id.required' => 'Kelas wajib dipilih.',

            'password.min' => 'Password minimal 12 karakter.',

            'password.confirmed' => 'Konfirmasi password tidak sesuai.',

            'password.prohibited' =>
                'Gunakan fitur Reset Password.',
        ];
    }
}
