<?php

namespace App\Services\Questions;

use App\Enums\QuestionType;
use App\Enums\QuestionVersionStatus;
use App\Models\Question;
use App\Models\QuestionMedia;
use App\Models\QuestionVersion;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use LogicException;

class QuestionPublicationService
{
    public function __construct(
        private readonly QuestionBankService $bank,
        private readonly ObjectiveQuestionService $objective,
        private readonly WrittenQuestionService $written,
        private readonly QuestionCreditService $credit,
        private readonly RichDocumentService $documents,
    ) {
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['question' => $message]);
    }

    private function media(Question $q, array $ids, bool $own): void
    {
        foreach ($ids as $id) {
            $file = QuestionMedia::query()->where('school_id', $q->school_id)
                ->where('subject_id', $q->subject_id)->find($id);
            if (
                !$file || ($own && (int) $file->origin_question_id !== (int) $q->id)
                || !in_array($file->mime, ['image/png', 'image/jpeg'], true)
                || !Storage::disk('question_media')->exists($file->path)
            ) {
                $this->invalid('Gambar soal atau stimulus tidak tersedia.');
            }
        }
    }

    public function validate(Question $q, QuestionVersion $v, bool $historical = false): void
    {
        if (
            $historical && ($v->status !== QuestionVersionStatus::Published || $v->published_at === null
                || (int) $v->question_id !== (int) $q->id || (int) $v->school_id !== (int) $q->school_id
                || (int) $v->subject_id !== (int) $q->subject_id)
        ) {
            $this->invalid('Referensi soal historis tidak valid.');
        }
        if (!$q->subject || (!$historical && !$q->subject->is_active)) {
            $this->invalid('Mata pelajaran tidak aktif.');
        }
        if (
            !is_string($v->title) || trim($v->title) === '' || mb_strlen($v->title) > 150
            || !is_string($v->prompt) || trim($v->prompt) === ''
            || !is_array($v->response_config) || !is_array($v->scoring_config)
        ) {
            $this->invalid('Lengkapi informasi, isi soal, dan pengaturan jawaban.');
        }
        try {
            // Checks schema, option keys and scoring contracts even for empty answers.
            $this->credit->credit($v, null);
        } catch (LogicException | \TypeError $e) {
            $this->invalid('Pengaturan jawaban tidak valid. Simpan ulang isi soal.');
        }
        if ($q->type->usesOptions()) {
            $data = $this->objective->editorData($q, $v);
            $mapped = in_array($q->type, [QuestionType::Categorical, QuestionType::Matching], true);
            $payload = ['version_id' => $v->id, 'prompt' => $v->prompt, 'method' => $data['method'], 'items' => $data['items']];
            if ($mapped) {
                $payload['targets'] = $data['targets'];
            }
            $this->objective->validateForImport($q->type, $payload);
            $r = $v->response_config;
            $items = $r['item_keys'];
            $targets = $r['target_keys'];
            $options = $v->options()->get();
            $keys = array_merge($items, $targets);
            if (
                $options->pluck('option_key')->all() !== $keys
                || $options->pluck('position')->all() !== range(1, count($keys))
            ) {
                $this->invalid('Urutan opsi tidak konsisten. Simpan ulang isi soal.');
            }
            foreach ($options as $index => $option) {
                $group = $index < count($items) ? ($mapped ? 'item' : 'choice') : 'target';
                $expected = $index < count($items) ? sprintf('item_%02d', $index + 1)
                    : sprintf('target_%02d', $index - count($items) + 1);
                if ($option->group_key !== $group || $option->option_key !== $expected) {
                    $this->invalid('Identitas opsi tidak konsisten.');
                }
            }
        } else {
            $data = $this->written->editorData($q, $v);
            $payload = ['version_id' => $v->id, 'prompt' => $v->prompt];
            if ($q->type === QuestionType::ShortAnswer) {
                $payload += ['case_sensitive' => $data['case_sensitive'], 'alternatives' => $data['alternatives']];
            } else {
                $payload += [
                    'guidance' => $data['guidance'],
                    'criteria' => array_map(fn($c) => [
                        'description' => $c['description'],
                        'max_points' => $c['max_points'],
                    ], $data['criteria'])
                ];
            }
            $this->written->validateForImport($q->type, $payload);
        }
        $fields = RichQuestionService::fields($v);
        $rich = $v->rich_content ?? [];
        if (!is_array($rich)) {
            $this->invalid('Format isi soal tidak valid.');
        }
        $targetKeys = $v->options()->where('group_key', 'target')->pluck('option_key')->all();
        foreach ($rich as $field => $entry) {
            if (
                !isset($fields[$field]) || !is_array($entry) || !is_string($entry['source'] ?? null)
                || ($entry['plain'] ?? null) !== $fields[$field]
            ) {
                $this->invalid('Format isi soal tidak sesuai dengan teks tersimpan.');
            }
            $parsed = $this->documents->parse($entry['source']);
            $plain = in_array($field, $targetKeys, true) ? str_replace("\n", ' ', $parsed['plain']) : $parsed['plain'];
            if ($plain !== $fields[$field]) {
                $this->invalid('Format isi soal tidak konsisten.');
            }
            $this->media($q, $parsed['media_ids'], true);
        }
        if ($v->stimulus_id !== null) {
            $stimulus = $v->stimulus;
            if (
                !$stimulus || (int) $stimulus->school_id !== (int) $q->school_id
                || (int) $stimulus->subject_id !== (int) $q->subject_id || trim((string) $stimulus->content) === ''
            ) {
                $this->invalid('Stimulus tidak valid.');
            }
            if ($stimulus->rich_source !== null) {
                $parsed = $this->documents->parse($stimulus->rich_source);
                if ($parsed['plain'] !== $stimulus->content) {
                    $this->invalid('Isi stimulus tidak konsisten.');
                }
                $this->media($q, $parsed['media_ids'], false);
            }
        }
    }

    public function publish(User $actor, int $id, int $versionId, string $expected): Question
    {
        return $this->bank->mutateDraft(
            $actor,
            $id,
            $versionId,
            function (Question $q, QuestionVersion $v) use ($expected) {
                DraftRevision::assertToken($v, $expected);
                $this->validate($q, $v);
                $v->status = QuestionVersionStatus::Published;
                $v->published_at = now();
                $v->save();
            }
        );
    }
}