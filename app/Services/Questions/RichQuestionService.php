<?php

namespace App\Services\Questions;

use App\Models\Question;
use App\Models\QuestionMedia;
use App\Models\QuestionStimulus;
use App\Models\QuestionVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RichQuestionService
{
    public function __construct(
        private readonly QuestionBankService $bank,
        private readonly RichDocumentService $documents
    ) {
    }

    public static function fields(QuestionVersion $version): array
    {
        $fields = ['prompt' => self::normalizeLines((string) $version->prompt)];
        foreach ($version->options()->get() as $option) {
            $fields[$option->option_key] = self::normalizeLines((string) $option->content);
        }
        return $fields;
    }

    private static function normalizeLines(string $text): string
    {
        return str_replace(["\r\n", "\r"], "\n", $text);
    }

    private function only(array $input, array $fields): void
    {
        foreach (array_diff(array_keys($input), [...$fields, '_token', '_method', '_draft_revision'])as $key) {
            throw ValidationException::withMessages([$key => 'Field tidak dapat diubah.']);
        }
    }

    /** Called inside mutateDraft, after existing editors have saved their data. */
    public static function prune(QuestionVersion $version): void
    {
        $previous = $version->rich_content;
        if (! is_array($previous) || $previous === []) { return; }
        $fields = self::fields($version);
        $kept = [];
        foreach ($previous as $key => $entry) {
            if (isset($fields[$key]) && is_array($entry)
                && ($entry['plain'] ?? null) === $fields[$key]
                && is_string($entry['source'] ?? null)) {
                $kept[$key] = $entry;
            }
        }
        if ($kept !== $previous) {
            $version->rich_content = $kept === [] ? null : $kept;
            $version->save();
        }
    }

    public function ready(QuestionVersion $version): bool
    {
        return trim((string) $version->prompt) !== ''
            && is_array($version->response_config)
            && is_array($version->scoring_config);
    }

    public function requireReady(QuestionVersion $version): void
    {
        if (! $this->ready($version)) {
            throw ValidationException::withMessages([
                'question' => 'Simpan isi soal dan pengaturan jawaban terlebih dahulu.',
            ]);
        }
    }

    public function source(QuestionVersion $version, string $field, string $plain): ?string
    {
        $entry = ($version->rich_content ?? [])[$field] ?? null;
        return is_array($entry) && ($entry['plain'] ?? null) === $plain
            && is_string($entry['source'] ?? null) ? $entry['source'] : null;
    }

    public function fingerprint(QuestionVersion $version, string $field, string $plain): string
    {
        return hash('sha256', json_encode([
            $field, $plain, $this->source($version, $field, $plain),
        ], JSON_THROW_ON_ERROR));
    }

    private function verifyMedia(Question $question, array $ids): void
    {
        if ($ids === []) { return; }
        $count = QuestionMedia::query()
            ->where('school_id', $question->school_id)
            ->where('subject_id', $question->subject_id)
            ->where('origin_question_id', $question->id)
            ->whereIn('id', $ids)->count();
        if ($count !== count($ids)) {
            throw ValidationException::withMessages([
                'source' => 'Salah satu gambar tidak tersedia untuk soal ini.',
            ]);
        }
    }

    public function save(User $actor, int $id, array $input): Question
    {
        $this->only($input, ['version_id', 'field', 'fingerprint', 'source']);
        $data = Validator::make($input, [
            'version_id' => ['required', 'integer', 'min:1'],
            'field' => ['required', 'string', 'max:40'],
            'fingerprint' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'source' => ['required', 'string', 'max:16000'],
        ])->validate();

        return $this->bank->mutateDraft($actor, $id, (int) $data['version_id'],
            function (Question $question, QuestionVersion $version) use ($data) {
                $this->requireReady($version);
                $fields = self::fields($version);
                $field = $data['field'];
                if (! array_key_exists($field, $fields)) {
                    throw ValidationException::withMessages(['field' => 'Bagian soal tidak tersedia.']);
                }
                if (! hash_equals($this->fingerprint($version, $field, $fields[$field]), $data['fingerprint'])) {
                    throw ValidationException::withMessages(['fingerprint' => 'Isi soal telah berubah. Muat ulang halaman sebelum menyimpan.']);
                }
                $document = $this->documents->parse($data['source']);
                $plain = $document['plain'];
                $this->verifyMedia($question, $document['media_ids']);

                if ($field === 'prompt') {
                    if (mb_strlen($plain) > 10000) {
                        throw ValidationException::withMessages(['source' => 'Isi pertanyaan maksimal 10000 karakter.']);
                    }
                    $version->prompt = $plain;
                } else {
                    $option = $version->options()->where('option_key', $field)->firstOrFail();
                    // The existing target editor uses a single-line input.
                    if ($option->group_key === 'target') {
                        $plain = str_replace("\n", ' ', $plain);
                    }
                    $max = $option->group_key === 'target' ? 1000 : 2000;
                    if (mb_strlen($plain) > $max) {
                        throw ValidationException::withMessages(['source' => "Isi opsi maksimal $max karakter."]);
                    }
                    $others = $version->options()
                        ->where('group_key', $option->group_key)
                        ->where('option_key', '!=', $field)->pluck('content');
                    $normalized = mb_strtolower(trim($plain));
                    foreach ($others as $other) {
                        if ($normalized === mb_strtolower(trim(self::normalizeLines((string) $other)))) {
                            throw ValidationException::withMessages(['source' => 'Isi opsi tidak boleh duplikat.']);
                        }
                    }
                    $option->content = $plain;
                    $option->save();
                }

                $content = $version->rich_content ?? [];
                $content[$field] = ['source' => $data['source'], 'plain' => $plain];
                $version->rich_content = $content;
                $version->save();
            }
        );
    }

    public function stimuli(User $actor, Question $question, QuestionVersion $version): Builder
    {
        $query = QuestionStimulus::query()
            ->where('school_id', $question->school_id)
            ->where('subject_id', $question->subject_id);
        if ($actor->isTeacher()) {
            $query->where(function ($q) use ($actor, $version) {
                $q->where('created_by', $actor->id);
                if ($version->stimulus_id !== null) {
                    $q->orWhere('id', $version->stimulus_id);
                }
            });
        }
        return $query;
    }

    public function createStimulus(User $actor, int $id, array $input): Question
    {
        $this->only($input, ['version_id', 'title', 'source']);
        $data = Validator::make($input, [
            'version_id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:150'],
            'source' => ['required', 'string', 'max:16000'],
        ])->validate();
        return $this->bank->mutateDraft($actor, $id, (int) $data['version_id'],
            function (Question $question, QuestionVersion $version) use ($actor, $data) {
                $this->requireReady($version);
                $document = $this->documents->parse($data['source']);
                $this->verifyMedia($question, $document['media_ids']);
                $stimulus = new QuestionStimulus();
                $stimulus->school_id = $question->school_id;
                $stimulus->subject_id = $question->subject_id;
                $stimulus->created_by = $actor->id;
                $stimulus->title = trim($data['title']);
                $stimulus->content = $document['plain'];
                $stimulus->rich_source = $data['source'];
                $stimulus->save();
                $version->stimulus_id = $stimulus->id;
                $version->save();
            }
        );
    }

    public function attachStimulus(User $actor, int $id, array $input): Question
    {
        $this->only($input, ['version_id', 'stimulus_id']);
        $data = Validator::make($input, [
            'version_id' => ['required', 'integer', 'min:1'],
            'stimulus_id' => ['present', 'nullable', 'integer', 'min:1'],
        ])->validate();
        return $this->bank->mutateDraft($actor, $id, (int) $data['version_id'],
            function (Question $question, QuestionVersion $version) use ($actor, $data) {
                $this->requireReady($version);
                $stimulusId = $data['stimulus_id'];
                if ($stimulusId !== null && ! $this->stimuli($actor, $question, $version)->whereKey($stimulusId)->exists()) {
                    throw ValidationException::withMessages(['stimulus_id' => 'Stimulus tidak tersedia.']);
                }
                $version->stimulus_id = $stimulusId;
                $version->save();
            }
        );
    }
}