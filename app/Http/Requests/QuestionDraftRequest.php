<?php

namespace App\Http\Requests;

use App\Enums\QuestionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuestionDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->canAccessSchool()
            && ($user->isAdmin() || $user->isTeacher());
    }

    public function rules(): array
    {
        $creating = $this->routeIs(
            'admin.questions.store',
            'teacher.questions.store'
        );

        return [
            'subject_id' => $creating
                ? ['required', 'integer', 'min:1']
                : ['missing'],

            'type' => $creating
                ? [
                    'required',
                    'string',
                    Rule::enum(QuestionType::class),
                ]
                : ['missing'],

            'title' => [
                'required',
                'string',
                'max:150',
            ],

            'competency' => [
                'nullable',
                'string',
                'max:255',
            ],

            // Managed exclusively by the application.

            'school_id' => ['missing'],
            'created_by' => ['missing'],
            'question_id' => ['missing'],
            'version_number' => ['missing'],
            'status' => ['missing'],
            'published_at' => ['missing'],
            'stimulus_id' => ['missing'],
            'prompt' => ['missing'],
            'tags' => ['missing'],
            'options' => ['missing'],
            'response_config' => ['missing'],
            'scoring_config' => ['missing'],
        ];
    }

    public function messages(): array
    {
        return [
            'subject_id.required' =>
                'Mata pelajaran wajib dipilih.',

            'subject_id.missing' =>
                'Mata pelajaran soal tidak dapat diubah.',

            'type.required' =>
                'Jenis soal wajib dipilih.',

            'type.enum' =>
                'Jenis soal tidak valid.',

            'type.missing' =>
                'Jenis soal tidak dapat diubah.',

            'title.required' =>
                'Judul internal soal wajib diisi.',

            'title.max' =>
                'Judul internal maksimal 150 karakter.',

            'competency.max' =>
                'Kompetensi maksimal 255 karakter.',
        ];
    }
}