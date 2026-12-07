<?php
namespace App\Services\Exams;

use App\Models\{ExamAttempt, QuestionVersion, QuestionMedia};
use App\Enums\QuestionVersionStatus;
use App\Services\Questions\{RichDocumentService, RichQuestionService, QuestionPublicationService};
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PracticeQuestionService
{
    public function __construct(
        private readonly RichDocumentService $documents,
        private readonly RichQuestionService $rich,
        private readonly QuestionPublicationService $publication
    ) {
    }

    public function versions(ExamAttempt $attempt): array
    {
        $exam = $attempt->examVersion()->with('examPackage')->firstOrFail();
        $subject = (int) $exam->examPackage->subject_id;
        $rows = $exam->practiceAssignments()->with('questionVersion.question', 'questionVersion.options', 'questionVersion.stimulus')->get();
        if (($exam->practice_config['required']??null)===false && ($exam->practice_config['duration_minutes']??null)===0) {
            abort_unless($rows->isEmpty(),409,'Referensi latihan nonaktif tidak konsisten.');
            return [];
        }
        abort_unless($rows->count() >= 1 && $rows->count() <= 20, 409, 'Daftar latihan tidak tersedia.');
        $main = $exam->questionAssignments()->with('questionVersion')->get()->map(fn($r) => (int) $r->questionVersion->question_id)->all();
        $seen = [];
        $result = [];
        foreach ($rows as $index => $row) {
            $v = $row->questionVersion;
            $q = $v?->question;
            abort_unless($v && $q && (int) $row->school_id === (int) $attempt->school_id
                && (int) $v->school_id === (int) $attempt->school_id && (int) $q->school_id === (int) $attempt->school_id
                && (int) $v->subject_id === $subject && (int) $q->subject_id === $subject
                && $v->status === QuestionVersionStatus::Published && $v->published_at !== null
                && $row->position === $index + 1 && !in_array((int) $q->id, $seen, true)
                && !in_array((int) $q->id, $main, true), 409, 'Referensi soal latihan tidak konsisten.');
            $seen[] = (int) $q->id;
            $result[(int) $v->id] = $v;
        }
        return $result;
    }
    public function validateAll(array $versions, bool $historical = false): void
    {
        foreach ($versions as $v)
            $this->publication->validate($v->question, $v, $historical);
    }
    private function renderField(QuestionVersion $v, string $field, string $plain, int $session, string $mediaRoute): string
    {
        $source = $this->rich->source($v, $field, $plain);
        return (string) ($source === null ? $this->documents->literal($plain) : $this->documents->render(
            $source,
            fn(int $id) => route($mediaRoute, [$session, $v->id, $id])
        ));
    }
    public function project(QuestionVersion $v, int $session, mixed $answer, string $mediaRoute = 'student.exam-sessions.practice.media'): array
    {
        $fields = RichQuestionService::fields($v);
        $items = [];
        $targets = [];
        foreach ($v->options as $o) {
            $option = [
                'key' => $o->option_key,
                'html' => $this->renderField($v, $o->option_key, $fields[$o->option_key], $session, $mediaRoute),
                'text' => (string) $o->content
            ];
            if ($o->group_key === 'target')
                $targets[] = $option;
            else
                $items[] = $option;
        }
        $stim = $v->stimulus;
        $html = $stim === null ? null : (string) ($stim->rich_source === null ? $this->documents->literal($stim->content)
            : $this->documents->render($stim->rich_source, fn(int $id) => route($mediaRoute, [$session, $v->id, $id])));
        return [
            'id' => (int) $v->id,
            'type' => $v->question->type->value,
            'type_label' => $v->question->type->label(),
            'prompt_html' => $this->renderField($v, 'prompt', $fields['prompt'], $session, $mediaRoute),
            'stimulus_html' => $html,
            'items' => $items,
            'targets' => $targets,
            'answer' => $answer,
            'max_length' => $v->response_config['max_length'] ?? null
        ];
    }
    private function invalid(): never
    {
        throw ValidationException::withMessages(['answer' => 'Format atau pilihan jawaban tidak valid.']);
    }
    // Normalize only response shape. Do NOT evaluate credit or expose correctness.
    public function normalize(QuestionVersion $v, mixed $answer): array|string|null
    {
        $type = $v->question->type->value;
        $items = $v->options->whereIn('group_key', ['item', 'choice'])->pluck('option_key')->all();
        $targets = $v->options->where('group_key', 'target')->pluck('option_key')->all();
        if ($answer === null || $answer === '')
            return null;
        if ($type === 'single_choice') {
            if (!is_string($answer) || !in_array($answer, $items, true))
                $this->invalid();
            return [$answer];
        }
        if ($type === 'multiple_choice') {
            if (!is_array($answer) || !array_is_list($answer) || count($answer) > count($items))
                $this->invalid();
            foreach ($answer as $k)
                if (!is_string($k) || !in_array($k, $items, true))
                    $this->invalid();
            if (count(array_unique($answer)) !== count($answer))
                $this->invalid();
            return array_values(array_intersect($items, $answer)) ?: null;
        }
        if (in_array($type, ['categorical', 'matching'], true)) {
            if (!is_array($answer) || count($answer) > count($items))
                $this->invalid();
            $mapped = [];
            foreach ($answer as $k => $val) {
                if (!in_array($k, $items, true))
                    $this->invalid();
                if ($val === null || $val === '')
                    continue;
                if (!is_string($val) || !in_array($val, $targets, true))
                    $this->invalid();
                $mapped[$k] = $val;
            }
            // Matching uses distinct targets; categorical allows reuse.
            if ($type === 'matching' && count(array_unique($mapped)) !== count($mapped))
                $this->invalid();
            ksort($mapped);
            return $mapped ?: null;
        }
        if (
            !in_array($type, ['short_answer', 'essay'], true) || !is_string($answer)
            || !mb_check_encoding($answer, 'UTF-8') || mb_strlen($answer) > ($type === 'short_answer' ? 1000 : 20000)
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $answer)
        )
            $this->invalid();
        return trim($answer) === '' ? null : $answer;
    }
    public function media(QuestionVersion $v, int $media): StreamedResponse
    {
        $q = $v->question;
        $file = QuestionMedia::query()->where('school_id', $q->school_id)->where('subject_id', $q->subject_id)->findOrFail($media);
        $allowed = false;
        if ((int) $file->origin_question_id === (int) $q->id) {
            foreach (RichQuestionService::fields($v) as $field => $plain) {
                $source = $this->rich->source($v, $field, $plain);
                if ($source !== null && in_array($media, $this->documents->parse($source)['media_ids'], true)) {
                    $allowed = true;
                    break;
                }
            }
        }
        if (!$allowed && $v->stimulus?->rich_source !== null) {
            $allowed = in_array($media, $this->documents->parse($v->stimulus->rich_source)['media_ids'], true);
        }
        abort_unless($allowed && in_array($file->mime, ['image/png', 'image/jpeg'], true), 404);
        $disk = Storage::disk('question_media');
        abort_unless($disk->exists($file->path), 404);
        return $disk->response($file->path, $file->mime === 'image/png' ? 'question.png' : 'question.jpg', [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; sandbox"
        ], 'inline');
    }
}