<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SemesterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->school !== null
            && $user->can(
                'manageAcademicCalendar',
                $user->school
            );
    }

    public function rules(): array
    {
        return [
            'number' => [
                'required',
                'integer',
                'in:1,2',
            ],

            'starts_on' => [
                'required',
                'date_format:Y-m-d',
            ],

            'ends_on' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:starts_on',
            ],

            'school_id' => ['prohibited'],
            'academic_year_id' => ['prohibited'],
            'is_active' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'number.required' =>
                'Jenis semester wajib dipilih.',

            'number.in' =>
                'Jenis semester tidak valid.',

            'starts_on.required' =>
                'Tanggal mulai wajib diisi.',

            'starts_on.date_format' =>
                'Format tanggal mulai tidak valid.',

            'ends_on.required' =>
                'Tanggal selesai wajib diisi.',

            'ends_on.date_format' =>
                'Format tanggal selesai tidak valid.',

            'ends_on.after_or_equal' =>
                'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ];
    }
}