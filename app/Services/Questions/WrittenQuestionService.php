<?php

namespace App\Services\Questions;

use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\QuestionVersion;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class WrittenQuestionService
{
    public function __construct(
        private readonly QuestionBankService $bank,
        private readonly WrittenCreditService $credit
    ) {
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function validateContent(QuestionType $type, array $input): array
    {
        abort_unless(in_array($type, [QuestionType::ShortAnswer, QuestionType::Essay], true), 404);
        $short = $type === QuestionType::ShortAnswer;
        $rules = [
            'version_id' => ['required', 'integer', 'min:1'],
            'prompt' => ['required', 'string', 'max:10000'],
            'case_sensitive' => $short ? ['required', 'boolean'] : ['missing'],
            'alternatives' => $short ? ['required', 'array', 'list', 'min:1', 'max:10'] : ['missing'],
            'guidance' => $short ? ['missing'] : ['nullable', 'string', 'max:10000'],
            'criteria' => $short ? ['missing'] : ['required', 'array', 'list', 'min:1', 'max:10'],
        ];
        if ($short) {
            $rules += [
                'alternatives.*' => ['required', 'array:text,credit_percent'],
                'alternatives.*.text' => ['required', 'string', 'max:1000'],
                'alternatives.*.credit_percent' => ['required', 'integer', 'min:1', 'max:100'],
            ];
        } else {
            $rules += [
                'criteria.*' => ['required', 'array:description,max_points'],
                'criteria.*.description' => ['required', 'string', 'max:500'],
                'criteria.*.max_points' => ['required', 'integer', 'min:1', 'max:100'],
            ];
        }
        foreach ([
            'school_id',
            'subject_id',
            'question_id',
            'created_by',
            'type',
            'status',
            'published_at',
            'version_number',
            'response_config',
            'scoring_config',
            'options',
            'stimulus_id',
            'title',
            'competency',
            'tags',
            'method',
            'items',
            'targets'
        ] as $field) {
            $rules[$field] = ['missing'];
        }
        $data = Validator::make($input, $rules, [
            'prompt.required' => 'Isi pertanyaan wajib diisi.',
            'alternatives.required' => 'Minimal satu alternatif jawaban wajib diisi.',
            'alternatives.max' => 'Maksimal sepuluh alternatif jawaban.',
            'alternatives.*.text.required' => 'Alternatif jawaban tidak boleh kosong.',
            'alternatives.*.credit_percent.integer' => 'Kredit harus berupa bilangan bulat.',
            'alternatives.*.credit_percent.min' => 'Kredit minimal 1%.',
            'alternatives.*.credit_percent.max' => 'Kredit maksimal 100%.',
            'criteria.required' => 'Minimal satu kriteria penilaian wajib diisi.',
            'criteria.max' => 'Maksimal sepuluh kriteria penilaian.',
            'criteria.*.description.required' => 'Deskripsi kriteria wajib diisi.',
            'criteria.*.max_points.integer' => 'Poin harus berupa bilangan bulat.',
            'criteria.*.max_points.min' => 'Poin maksimum minimal 1.',
            'criteria.*.max_points.max' => 'Poin maksimum tidak boleh melebihi 100.',
        ])->validate();
        $data['prompt'] = trim($data['prompt']);
        if ($this->credit->normalize($data['prompt'], true) === '') {
            $this->invalid('prompt', 'Isi pertanyaan wajib diisi.');
        }
        return $data;
    }

    private function shortConfiguration(array $data): array
    {
        $caseSensitive = (bool) $data['case_sensitive'];
        $alternatives = [];
        $seen = [];
        $hasFullCredit = false;
        foreach ($data['alternatives'] as $index => $alternative) {
            $text = trim($alternative['text']);
            $percent = (int) $alternative['credit_percent'];
            $normalized = $this->credit->normalize($text, $caseSensitive);
            if ($normalized === '' || in_array($normalized, $seen, true)) {
                $this->invalid("alternatives.$index.text", 'Alternatif jawaban tidak boleh kosong atau duplikat.');
            }
            $seen[] = $normalized;
            $alternatives[] = ['text' => $text, 'credit_percent' => $percent];
            $hasFullCredit = $hasFullCredit || $percent === 100;
        }
        if (!$hasFullCredit) {
            $this->invalid('alternatives', 'Minimal satu jawaban harus memiliki kredit 100%.');
        }
        return [
            'schema_version' => 1,
            'method' => 'accepted_answers',
            'case_sensitive' => $caseSensitive,
            'accepted_answers' => $alternatives
        ];
    }

    private function essayConfiguration(array $data): array
    {
        $criteria = [];
        $seen = [];
        foreach ($data['criteria'] as $index => $criterion) {
            $description = trim($criterion['description']);
            $normalized = $this->credit->normalize($description, false);
            if ($normalized === '' || in_array($normalized, $seen, true)) {
                $this->invalid("criteria.$index.description", 'Kriteria penilaian tidak boleh kosong atau duplikat.');
            }
            $seen[] = $normalized;
            $criteria[] = [
                'key' => sprintf('criterion_%02d', $index + 1),
                'description' => $description,
                'max_points' => (int) $criterion['max_points']
            ];
        }
        $guidance = trim($data['guidance'] ?? '');
        return [
            'schema_version' => 1,
            'method' => 'manual_rubric',
            'guidance' => $guidance === '' ? null : $guidance,
            'criteria' => $criteria
        ];
    }

    public function validateForImport(QuestionType $type, array $input): void
    {
        $data = $this->validateContent($type, $input);
        if ($type === QuestionType::ShortAnswer) {
            $this->shortConfiguration($data);
        } else {
            $this->essayConfiguration($data);
        }
    }

    public function save(User $actor, int $questionId, array $input): Question
    {
        $reference = Validator::make($input, [
            'version_id' => ['required', 'integer', 'min:1'],
        ])->validate();
        return $this->bank->mutateDraft(
            $actor,
            $questionId,
            (int) $reference['version_id'],
            function (Question $question, QuestionVersion $version) use ($input) {
                $type = $question->type;
                $data = $this->validateContent($type, $input);
                $short = $type === QuestionType::ShortAnswer;
                $scoring = $short ? $this->shortConfiguration($data) : $this->essayConfiguration($data);
                $version->prompt = $data['prompt'];
                $version->response_config = [
                    'schema_version' => 1,
                    'type' => $type->value,
                    'max_length' => $short ? WrittenCreditService::SHORT_MAX_LENGTH : WrittenCreditService::ESSAY_MAX_LENGTH,
                ];
                $version->scoring_config = $scoring;
                $version->options()->delete();
                $version->save();
            }
        );
    }

    public function editorData(Question $question, QuestionVersion $version): array
    {
        $type = $question->type;
        abort_unless(in_array($type, [QuestionType::ShortAnswer, QuestionType::Essay], true)
            && (int) $version->question_id === (int) $question->id, 404);
        $scoring = $version->scoring_config ?? [];
        $short = $type === QuestionType::ShortAnswer;
        $alternatives = $short ? ($scoring['accepted_answers'] ?? []) : [];
        $criteria = $short ? [] : ($scoring['criteria'] ?? []);
        if ($short && $alternatives === []) {
            $alternatives = [['text' => '', 'credit_percent' => 100]];
        }
        if (!$short && $criteria === []) {
            $criteria = [['description' => '', 'max_points' => 10]];
        }
        return [
            'type' => $type->value,
            'version_id' => $version->id,
            'prompt' => $version->prompt ?? '',
            'case_sensitive' => ($scoring['case_sensitive'] ?? false) ? '1' : '0',
            'alternatives' => $alternatives,
            'guidance' => $scoring['guidance'] ?? '',
            'criteria' => $criteria
        ];
    }
}