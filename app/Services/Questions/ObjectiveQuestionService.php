<?php

namespace App\Services\Questions;

use App\Enums\QuestionCreditMethod;
use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\QuestionVersion;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ObjectiveQuestionService
{
    public function __construct(
        private readonly QuestionBankService $bank
    ) {
    }

    private function isMapped(QuestionType $type): bool
    {
        return in_array($type, [
            QuestionType::Categorical,
            QuestionType::Matching,
        ], true);
    }

    private function invalid(
        string $field,
        string $message
    ): never {
        throw ValidationException::withMessages([
            $field => $message,
        ]);
    }

    private function validateContent(
        QuestionType $type,
        array $input
    ): array {
        abort_unless($type->usesOptions(), 404);

        $mapped = $this->isMapped($type);

        $methods = array_map(
            fn($method) => $method->value,
            QuestionCreditMethod::forType($type)
        );

        $rules = [
            'version_id' => ['required', 'integer', 'min:1'],

            'prompt' => ['required', 'string', 'max:10000'],

            'method' => ['required', Rule::in($methods)],

            'items' => [
                'required',
                'array',
                'list',
                'min:2',
                'max:10',
            ],

            'items.*' => [
                'required',
                $mapped ? 'array:content,target'
                : 'array:content,correct',
            ],

            'items.*.content' => [
                'required',
                'string',
                'max:2000',
            ],

            'items.*.correct' => $mapped
                ? ['missing']
                : ['required', 'boolean'],

            'items.*.target' => $mapped
                ? ['required', 'integer', 'min:0', 'max:14']
                : ['missing'],

            'targets' => $mapped
                ? [
                    'required',
                    'array',
                    'list',
                    'min:2',
                    $type === QuestionType::Categorical
                    ? 'max:5'
                    : 'max:15',
                ]
                : ['missing'],

            'targets.*' => [
                'required',
                'string',
                'max:1000',
            ],

            // Server-managed fields.
            'school_id' => ['missing'],
            'subject_id' => ['missing'],
            'question_id' => ['missing'],
            'created_by' => ['missing'],
            'type' => ['missing'],
            'status' => ['missing'],
            'published_at' => ['missing'],
            'version_number' => ['missing'],
            'response_config' => ['missing'],
            'scoring_config' => ['missing'],
            'options' => ['missing'],
            'stimulus_id' => ['missing'],
            'title' => ['missing'],
            'competency' => ['missing'],
        ];

        $data = Validator::make(
            $input,
            $rules,
            [
                'prompt.required' =>
                    'Isi pertanyaan wajib diisi.',

                'method.in' =>
                    'Metode kredit tidak sesuai jenis soal.',

                'items.min' =>
                    'Minimal terdapat dua pilihan atau item.',

                'items.max' =>
                    'Maksimal terdapat sepuluh pilihan atau item.',

                'items.*.content.required' =>
                    'Isi setiap pilihan atau pernyataan wajib diisi.',

                'items.*.target.required' =>
                    'Setiap item wajib memiliki kunci jawaban.',

                'targets.min' =>
                    'Minimal tersedia dua target jawaban.',
            ]
        )->validate();

        $data['prompt'] = trim($data['prompt']);

        if ($data['prompt'] === '') {
            $this->invalid(
                'prompt',
                'Isi pertanyaan wajib diisi.'
            );
        }

        $seenContents = [];
        $correctCount = 0;

        foreach ($data['items'] as $index => &$item) {
            $item['content'] = trim($item['content']);

            $normalized = mb_strtolower($item['content']);

            if (
                $normalized === ''
                || in_array($normalized, $seenContents, true)
            ) {
                $this->invalid(
                    "items.$index.content",
                    'Isi item tidak boleh kosong atau duplikat.'
                );
            }

            $seenContents[] = $normalized;

            if (!$mapped) {
                $item['correct'] = (bool) $item['correct'];

                if ($item['correct']) {
                    $correctCount++;
                }
            }
        }

        unset($item);

        if ($type === QuestionType::SingleChoice) {
            if ($correctCount !== 1) {
                $this->invalid(
                    'items',
                    'Pilihan ganda harus memiliki tepat satu '
                    . 'jawaban benar.'
                );
            }
        }

        if ($type === QuestionType::MultipleChoice) {
            if (
                $correctCount < 1
                || $correctCount === count($data['items'])
            ) {
                $this->invalid(
                    'items',
                    'PG kompleks harus memiliki minimal satu '
                    . 'jawaban benar dan satu jawaban salah.'
                );
            }
        }

        if ($mapped) {
            $seenTargets = [];
            $usedTargets = [];

            foreach ($data['targets'] as $index => &$target) {
                $target = trim($target);

                $normalized = mb_strtolower($target);

                if (
                    $normalized === ''
                    || in_array($normalized, $seenTargets, true)
                ) {
                    $this->invalid(
                        "targets.$index",
                        'Target tidak boleh kosong atau duplikat.'
                    );
                }

                $seenTargets[] = $normalized;
            }

            unset($target);

            foreach ($data['items'] as $index => &$item) {
                $targetIndex = (int) $item['target'];

                if (
                    !array_key_exists(
                        $targetIndex,
                        $data['targets']
                    )
                ) {
                    $this->invalid(
                        "items.$index.target",
                        'Target jawaban tidak tersedia.'
                    );
                }

                if (
                    $type === QuestionType::Matching
                    && in_array(
                        $targetIndex,
                        $usedTargets,
                        true
                    )
                ) {
                    $this->invalid(
                        "items.$index.target",
                        'Target pasangan sudah digunakan.'
                    );
                }

                $usedTargets[] = $targetIndex;

                $item['target'] = $targetIndex;
            }

            unset($item);
        }

        return $data;
    }

    public function validateForImport(QuestionType $type, array $input): void
    {
        $this->validateContent($type, $input);
    }

    public function save(
        User $actor,
        int $questionId,
        array $input
    ): Question {
        $reference = Validator::make($input, [
            'version_id' => [
                'required',
                'integer',
                'min:1',
            ],
        ])->validate();

        return $this->bank->mutateDraft(
            $actor,
            $questionId,
            (int) $reference['version_id'],
            function (Question $question, QuestionVersion $version) use ($input) {
                $type = $question->type;

                $data = $this->validateContent(
                    $type,
                    $input
                );

                $mapped = $this->isMapped($type);

                $itemKeys = [];
                $targetKeys = [];
                $correctKeys = [];
                $correctPairs = [];

                // Replace options only inside the draft transaction.
                $version->options()->delete();

                foreach ($data['items'] as $index => $item) {
                    $key = sprintf('item_%02d', $index + 1);

                    $itemKeys[] = $key;

                    $this->insertOption(
                        $version,
                        $key,
                        $mapped ? 'item' : 'choice',
                        $item['content'],
                        $index + 1
                    );

                    if ($mapped) {
                        $correctPairs[$key] = sprintf(
                            'target_%02d',
                            $item['target'] + 1
                        );
                    } elseif ($item['correct']) {
                        $correctKeys[] = $key;
                    }
                }

                foreach (
                    ($data['targets'] ?? [])
                    as $index => $content
                ) {
                    $key = sprintf(
                        'target_%02d',
                        $index + 1
                    );

                    $targetKeys[] = $key;

                    $this->insertOption(
                        $version,
                        $key,
                        'target',
                        $content,
                        count($itemKeys) + $index + 1
                    );
                }

                $version->prompt = $data['prompt'];

                $version->response_config = [
                    'schema_version' => 1,
                    'type' => $type->value,
                    'item_keys' => $itemKeys,
                    'target_keys' => $targetKeys,
                ];

                $version->scoring_config = array_merge(
                    [
                        'schema_version' => 1,
                        'method' => $data['method'],
                    ],
                    $mapped
                    ? ['correct_pairs' => $correctPairs]
                    : ['correct_option_keys' => $correctKeys]
                );

                $version->save();
            }
        );
    }

    private function insertOption(
        QuestionVersion $version,
        string $key,
        string $group,
        string $content,
        int $position
    ): void {
        $option = new QuestionOption();

        $option->school_id = $version->school_id;
        $option->question_version_id = $version->id;
        $option->option_key = $key;
        $option->group_key = $group;
        $option->content = $content;
        $option->position = $position;

        $option->save();
    }

    public function editorData(
        Question $question,
        QuestionVersion $version
    ): array {
        $type = $question->type;

        abort_unless(
            $type->usesOptions()
            && (int) $version->question_id
            === (int) $question->id,
            404
        );

        $mapped = $this->isMapped($type);

        $options = $version->options;

        $items = $options
            ->where('group_key', $mapped ? 'item' : 'choice')
            ->values();

        $targets = $options
            ->where('group_key', 'target')
            ->values();

        $targetIndexes = array_flip(
            $targets->pluck('option_key')->all()
        );

        $scoring = $version->scoring_config ?? [];

        $rows = [];

        foreach ($items as $item) {
            if ($mapped) {
                $correctTarget = $scoring['correct_pairs']
                [$item->option_key] ?? '';

                $rows[] = [
                    'content' => $item->content,
                    'target' =>
                        isset($targetIndexes[$correctTarget])
                        ? (string) $targetIndexes[$correctTarget]
                        : '',
                ];
            } else {
                $rows[] = [
                    'content' => $item->content,
                    'correct' => in_array(
                        $item->option_key,
                        $scoring['correct_option_keys'] ?? [],
                        true
                    ),
                ];
            }
        }

        if ($rows === []) {
            $count = $mapped ? 2 : 4;

            for ($i = 0; $i < $count; $i++) {
                $rows[] = $mapped
                    ? ['content' => '', 'target' => '']
                    : ['content' => '', 'correct' => false];
            }
        }

        $targetRows = $targets->pluck('content')->all();

        if ($mapped && $targetRows === []) {
            $targetRows = $type === QuestionType::Categorical
                ? ['Benar', 'Salah']
                : ['', ''];
        }

        return [
            'type' => $type->value,
            'version_id' => $version->id,
            'prompt' => $version->prompt ?? '',
            'method' => $scoring['method'] ?? 'all_or_nothing',
            'items' => $rows,
            'targets' => $targetRows,
        ];
    }
}