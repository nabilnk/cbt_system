<?php

namespace App\Http\Controllers;

use App\Services\Questions\QuestionBankService;
use App\Services\Questions\QuestionMediaService;
use App\Services\Questions\RichDocumentService;
use App\Services\Questions\RichQuestionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RichQuestionController extends Controller
{
    public function __construct(
        private readonly QuestionBankService $bank,
        private readonly RichQuestionService $rich,
        private readonly RichDocumentService $documents,
        private readonly QuestionMediaService $media
    ) {
    }

    private function prefix(Request $request): string
    {
        return $request->user()->isAdmin() ? 'admin.questions' : 'teacher.questions';
    }

    private function backToEditor(Request $request, int $id, string $message, string $field = 'prompt'): RedirectResponse
    {
        return redirect()->route($this->prefix($request).'.rich.edit', [
            'question' => $id, 'field' => $field,
        ])->with('success', $message);
    }

    public function edit(Request $request, int $question): View
    {
        $record = $this->bank->find($request->user(), $question);
        $version = $record->latestVersion;
        abort_unless($version !== null, 404);
        $routePrefix = $this->prefix($request);
        $fields = RichQuestionService::fields($version);
        $field = $request->query('field', 'prompt');
        abort_unless(is_string($field) && array_key_exists($field, $fields), 404);
        $source = $this->rich->source($version, $field, $fields[$field]);
        $mediaUrl = fn (int $id) => route($routePrefix.'.media.show', [
            'question' => $question, 'media' => $id,
        ]);
        $preview = [];
        foreach ($fields as $key => $plain) {
            $markup = $this->rich->source($version, $key, $plain);
            $preview[$key] = $markup !== null
                ? $this->documents->render($markup, $mediaUrl)
                : $this->documents->literal($plain);
        }
        $stimulus = $version->stimulus;
        $stimulusHtml = $stimulus === null ? null : (
            $stimulus->rich_source !== null
                ? $this->documents->render($stimulus->rich_source, $mediaUrl)
                : $this->documents->literal($stimulus->content)
        );
        $labels = ['prompt' => 'Pertanyaan'];
        foreach ($version->options()->get() as $option) {
            $number = (int) substr($option->option_key, -2);
            $labels[$option->option_key] = match ($option->group_key) {
                'choice' => 'Pilihan '.$number,
                'item' => 'Pernyataan / Item '.$number,
                'target' => 'Kategori / Target '.$number,
                default => 'Opsi '.$number,
            };
        }
        return view('question-bank.rich', [
            'question' => $record, 'version' => $version,
            'routePrefix' => $routePrefix, 'ready' => $this->rich->ready($version),
            'field' => $field, 'labels' => $labels,
            'source' => $source ?? $fields[$field],
            'fingerprint' => $this->rich->fingerprint($version, $field, $fields[$field]),
            'preview' => $preview, 'stimulus' => $stimulus, 'stimulusHtml' => $stimulusHtml,
            'mediaFiles' => $this->media->files($record)->get(),
            'stimuli' => $this->rich->stimuli($request->user(), $record, $version)->orderBy('title')->orderBy('id')->get(),
        ]);
    }

    public function update(Request $request, int $question): RedirectResponse
    {
        $this->rich->save($request->user(), $question, $request->all());
        return $this->backToEditor($request, $question, 'Format soal berhasil disimpan.', $request->input('field'));
    }

    public function storeMedia(Request $request, int $question): RedirectResponse
    {
        $data = $request->validate([
            'version_id' => ['required', 'integer', 'min:1'],
            'image' => ['required', 'file', 'max:2048'],
        ]);
        $this->media->upload($request->user(), $question, (int) $data['version_id'], $data['image']);
        return $this->backToEditor($request, $question, 'Gambar berhasil diunggah. Pilih gambar untuk menyisipkannya.');
    }

    public function showMedia(Request $request, int $question, int $media): StreamedResponse
    {
        return $this->media->show($request->user(), $question, $media);
    }

    public function storeStimulus(Request $request, int $question): RedirectResponse
    {
        $this->rich->createStimulus($request->user(), $question, $request->all());
        return $this->backToEditor($request, $question, 'Stimulus baru berhasil disimpan dan digunakan.');
    }

    public function updateStimulus(Request $request, int $question): RedirectResponse
    {
        $this->rich->attachStimulus($request->user(), $question, $request->all());
        return $this->backToEditor($request, $question, 'Stimulus soal berhasil diperbarui.');
    }
}