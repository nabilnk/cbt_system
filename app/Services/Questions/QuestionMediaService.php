<?php

namespace App\Services\Questions;

use App\Models\Question;
use App\Models\QuestionMedia;
use App\Models\QuestionVersion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class QuestionMediaService
{
    public function __construct(
        private readonly QuestionBankService $bank,
        private readonly RichQuestionService $rich,
        private readonly RichDocumentService $documents
    ) {
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['image' => $message]);
    }

    public function files(Question $question)
    {
        return QuestionMedia::query()->where('school_id', $question->school_id)
            ->where('subject_id', $question->subject_id)
            ->where('origin_question_id', $question->id)->orderBy('id');
    }

    private function encode(UploadedFile $file): array
    {
        if (!$file->isValid() || $file->getSize() > 2 * 1024 * 1024) {
            $this->invalid('Ukuran gambar maksimal 2 MB.');
        }
        $raw = file_get_contents($file->getRealPath());
        if ($raw === false || strlen($raw) > 2 * 1024 * 1024) {
            $this->invalid('Ukuran gambar maksimal 2 MB.');
        }
        $info = @getimagesizefromstring($raw);
        if ($info === false || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            $this->invalid('Gunakan gambar PNG atau JPEG yang valid.');
        }
        [$width, $height, $type] = $info;
        if ($width < 1 || $height < 1 || $width > 2400 || $height > 2400 || $width * $height > 4000000) {
            $this->invalid('Dimensi gambar maksimal 2400 piksel per sisi dan 4 juta piksel total.');
        }
        if (!extension_loaded('gd')) {
            throw new \RuntimeException('PHP GD extension is required.');
        }
        try {
            $image = @imagecreatefromstring($raw);
        } catch (\ValueError) {
            $this->invalid('Gambar tidak dapat dibaca.');
        }
        if ($image === false) {
            $this->invalid('Gambar tidak dapat dibaca.');
        }
        ob_start();
        try {
            if ($type === IMAGETYPE_PNG) {
                imagealphablending($image, false);
                imagesavealpha($image, true);
                $ok = imagepng($image, null, 6);
                $mime = 'image/png';
                $extension = 'png';
            } else {
                $ok = imagejpeg($image, null, 90);
                $mime = 'image/jpeg';
                $extension = 'jpg';
            }
            $bytes = (string) ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($image);
        }
        if (!$ok || $bytes === '' || strlen($bytes) > 6 * 1024 * 1024) {
            $this->invalid('Gambar hasil pemrosesan terlalu besar atau tidak valid.');
        }
        return compact('bytes', 'mime', 'extension', 'width', 'height');
    }

    public function validateImportImage(UploadedFile $file): void
    {
        $this->encode($file);
    }

    public function upload(User $actor, int $id, int $versionId, UploadedFile $file, ?callable $trackPath = null): QuestionMedia
    {
        // Authorize before decoding the image; recheck inside the locked transaction.
        $question = $this->bank->find($actor, $id);
        $version = $question->latestVersion;
        abort_unless($version !== null, 404);
        if (!$version->isDraft() || (int) $version->id !== $versionId) {
            throw ValidationException::withMessages(['version_id' => 'Versi soal tidak dapat diubah.']);
        }
        $this->rich->requireReady($version);
        if ($this->files($question)->count() >= 20) {
            $this->invalid('Maksimal 20 gambar per soal.');
        }
        $encoded = $this->encode($file);
        $path = 'cbt-question-media/' . $question->school_id . '/' . Str::uuid() . '.' . $encoded['extension'];
        $disk = Storage::disk('question_media');
        $created = null;
        try {
            if (!$disk->put($path, $encoded['bytes'])) {
                throw new \RuntimeException('Unable to store question image.');
            }
            if ($trackPath !== null) {
                $trackPath($path);
            }
            $this->bank->mutateDraft(
                $actor,
                $id,
                $versionId,
                function (Question $question, QuestionVersion $version) use ($actor, $encoded, $path, &$created) {
                    $this->rich->requireReady($version);
                    if ($this->files($question)->count() >= 20) {
                        $this->invalid('Maksimal 20 gambar per soal.');
                    }
                    $media = new QuestionMedia();
                    $media->school_id = $question->school_id;
                    $media->subject_id = $question->subject_id;
                    $media->origin_question_id = $question->id;
                    $media->created_by = $actor->id;
                    $media->path = $path;
                    $media->mime = $encoded['mime'];
                    $media->bytes = strlen($encoded['bytes']);
                    $media->width = $encoded['width'];
                    $media->height = $encoded['height'];
                    $media->save();
                    $created = $media;
                }
            );
            return $created;
        } catch (Throwable $e) {
            // Compensating cleanup; disk + DB cannot share an atomic transaction.
            try {
                $disk->delete($path);
            } catch (Throwable $cleanup) {
                report($cleanup);
            }
            throw $e;
        }
    }

    public function show(User $actor, int $id, int $mediaId): StreamedResponse
    {
        $question = $this->bank->find($actor, $id);
        $media = QuestionMedia::query()->where('school_id', $question->school_id)
            ->where('subject_id', $question->subject_id)->findOrFail($mediaId);
        $allowed = (int) $media->origin_question_id === (int) $question->id;
        if (!$allowed) {
            $stimulus = $question->latestVersion?->stimulus;
            if ($stimulus?->rich_source !== null) {
                $ids = $this->documents->parse($stimulus->rich_source)['media_ids'];
                $allowed = in_array((int) $media->id, $ids, true);
            }
        }
        abort_unless($allowed, 404);
        abort_unless(in_array($media->mime, ['image/png', 'image/jpeg'], true), 404);
        $disk = Storage::disk('question_media');
        abort_unless($disk->exists($media->path), 404);
        $filename = $media->mime === 'image/png' ? 'question.png' : 'question.jpg';
        return $disk->response($media->path, $filename, [
            'Content-Type' => $media->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ], 'inline');
    }
}