<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TeacherAssignmentRequest extends FormRequest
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
            'subject_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'semester_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'school_class_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'school_id' => ['prohibited'],
            'teacher_id' => ['prohibited'],
            'academic_year_id' => ['prohibited'],
            'is_active' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'subject_id.required' =>
                'Mata pelajaran wajib dipilih.',

            'semester_id.required' =>
                'Semester wajib dipilih.',

            'school_class_id.required' =>
                'Kelas wajib dipilih.',
        ];
    }
}