<?php

namespace App\Services\Questions;

use App\Models\Question;
use App\Models\QuestionMedia;
use App\Models\QuestionVersion;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class QuestionImportService
{
    public function __construct(
        private readonly QuestionBankService $bank,
        private readonly QuestionImportDocument $documents,
        private readonly QuestionImportCompiler $compiler,
        private readonly ObjectiveQuestionService $objective,
        private readonly WrittenQuestionService $written,
        private readonly RichQuestionService $rich,
        private readonly QuestionMediaService $media
    ) {}

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    private function subject(User $actor, int $subjectId): void
    {
        if (! $this->bank->availableSubjects($actor)->whereKey($subjectId)->exists()) {
            $this->invalid('subject_id', 'Mata pelajaran tidak tersedia atau tidak dapat Anda akses.');
        }
    }

    private function cacheKey(string $token): string { return 'cbt:question-import:'.$token; }

    public function preview(User $actor, string $sessionId, int $subjectId, UploadedFile $file): array
    {
        $this->subject($actor, $subjectId);
        $groups = $this->compiler->group($this->documents->read($file));
        $records = []; $summaries = []; $definitions = [];
        foreach ($groups as $key=>$rows) {
            try {
                $record = $this->compiler->compile($key, $rows);
                $stimulusKey = $record['stimulusKey'];
                if ($record['stimulus'] !== null) {
                    if (isset($definitions[$stimulusKey])) { $this->invalid('file','Kode stimulus sudah didefinisikan.'); }
                    $definitions[$stimulusKey] = true;
                } elseif ($stimulusKey !== '' && ! isset($definitions[$stimulusKey])) {
                    $this->invalid('file','Definisi stimulus harus berada pada soal yang lebih awal.');
                }
                $records[] = $record;
                $summaries[] = $this->compiler->summary($record) + ['errors'=>[]];
            } catch (ValidationException $e) {
                $messages = [];
                foreach ($e->errors() as $errors) {
                    foreach ($errors as $message) { $messages[] = $message; }
                }
                $summaries[] = ['key'=>$key, 'title'=>'', 'type'=>'', 'prompt'=>'', 'configuration'=>[],
                    'images'=>0, 'stimulus'=>'', 'errors'=>$messages, 'locations'=>array_unique(array_column($rows, 'location'))];
            }
        }
        $token = null;
        $valid = count($records) === count($groups);
        if ($valid) {
            $token = (string) Str::uuid();
            $payload = [
                'school_id'=>(int)$actor->school_id, 'actor_id'=>(int)$actor->id,
                'role'=>$actor->role->value, 'session_id'=>$sessionId,
                'subject_id'=>$subjectId, 'format'=>strtolower($file->getClientOriginalExtension()),
                'expires_at'=>now()->addMinutes(15)->timestamp, 'records'=>$records,
            ];
            $json = json_encode($payload, JSON_THROW_ON_ERROR);
            if (strlen($json) > 4*1024*1024) { $this->invalid('file', 'Isi preview terlalu besar. Bagi dokumen menjadi beberapa file.'); }
            if (! Cache::put($this->cacheKey($token), Crypt::encryptString($json), now()->addMinutes(15))) {
                throw new \RuntimeException('Unable to store import preview.');
            }
        }
        return ['rows'=>$summaries, 'valid'=>$valid, 'token'=>$token, 'subjectId'=>$subjectId,
            'total'=>count($groups), 'validCount'=>count($records)];
    }

    private function materializeSource(User $actor, Question $q, int $versionId, array $field, array &$paths): string
    {
        $ids = [];
        foreach ($field['images'] as $image) {
            $media = $this->compiler->withImage($image['bytes'], function ($file) use ($actor,$q,$versionId,&$paths) {
                return $this->media->upload($actor, $q->id, $versionId, $file,
                    function (string $path) use (&$paths) { $paths[] = $path; });
            });
            $ids[] = (int)$media->id;
        }
        return $this->compiler->source($field, $ids);
    }

    private function persist(User $actor, int $subjectId, array $record, array &$stimuli, array &$paths): Question
    {
        $q = $this->bank->createDraft($actor, $record['metadata'] + ['subject_id'=>$subjectId]);
        $versionId = (int)$q->latestVersion->id;
        $payload = $record['payload']; $payload['version_id'] = $versionId;
        if ($q->type->usesOptions()) { $this->objective->save($actor,$q->id,$payload); }
        else { $this->written->save($actor,$q->id,$payload); }

        foreach ($record['rich'] as $field=>$content) {
            $source = $this->materializeSource($actor,$q,$versionId,$content,$paths);
            $v = QuestionVersion::query()->findOrFail($versionId);
            $plain = RichQuestionService::fields($v)[$field];
            $this->rich->save($actor,$q->id,[
                'version_id'=>$versionId, 'field'=>$field, 'source'=>$source,
                'fingerprint'=>$this->rich->fingerprint($v,$field,$plain),
            ]);
        }
        $key = $record['stimulusKey'];
        if ($record['stimulus'] !== null) {
            $source = $this->materializeSource($actor,$q,$versionId,$record['stimulus'],$paths);
            $this->rich->createStimulus($actor,$q->id,[
                'version_id'=>$versionId, 'title'=>$record['stimulusTitle'], 'source'=>$source,
            ]);
            $stimuli[$key] = (int)QuestionVersion::query()->findOrFail($versionId)->stimulus_id;
        } elseif ($key !== '') {
            $this->rich->attachStimulus($actor,$q->id,[
                'version_id'=>$versionId, 'stimulus_id'=>$stimuli[$key],
            ]);
        }
        return $q;
    }

    public function commit(User $actor, string $sessionId, string $token): int
    {
        $encrypted = Cache::get($this->cacheKey($token));
        if (! is_string($encrypted)) { $this->invalid('token','Preview kedaluwarsa atau telah digunakan.'); }
        try { $payload = json_decode(Crypt::decryptString($encrypted),true,512,JSON_THROW_ON_ERROR); }
        catch (Throwable $e) { $this->invalid('token','Preview tidak valid.'); }
        abort_unless(($payload['school_id']??null)===(int)$actor->school_id
            && ($payload['actor_id']??null)===(int)$actor->id
            && ($payload['role']??null)===$actor->role->value
            && ($payload['session_id']??null)===$sessionId,403);
        $paths = [];
        try {
            // No outer retry: file writes are side effects, compensated on failure.
            $count = DB::transaction(function () use ($actor,$payload,$token,&$paths) {
                $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
                $fresh = $school->users()->findOrFail($actor->id);
                $fresh->setRelation('school',$school);
                abort_unless($fresh->role === $actor->role && $fresh->canAccessSchool(),403);
                if (now()->timestamp >= $payload['expires_at'] || DB::table('question_imports')->where('token',$token)->exists()) {
                    $this->invalid('token','Preview kedaluwarsa atau telah digunakan.');
                }
                $subjectId = (int)$payload['subject_id']; $this->subject($fresh,$subjectId);
                $stimuli=[]; $questions=[];
                foreach ($payload['records'] as $record) {
                    // Existing editor validation is repeated during persistence.
                    $questions[] = $this->persist($fresh,$subjectId,$record,$stimuli,$paths)->id;
                }
                $count = count($questions);
                $importId = DB::table('question_imports')->insertGetId([
                    'school_id'=>$school->id, 'subject_id'=>$subjectId, 'actor_id'=>$fresh->id,
                    'token'=>$token, 'format'=>$payload['format'], 'question_count'=>$count,
                    'created_at'=>now(), 'updated_at'=>now(),
                ]);
                DB::table('question_import_items')->insert(array_map(fn ($id)=>[
                    'school_id'=>$school->id,'subject_id'=>$subjectId,'question_import_id'=>$importId,'question_id'=>$id,
                ], $questions));
                return $count;
            },1);
        } catch (Throwable $e) {
            foreach (array_unique($paths) as $path) {
                try {
                    // If DB outcome cannot be verified, retain file instead of deleting a committed image.
                    if (! QuestionMedia::query()->where('path',$path)->exists()) { Storage::disk('question_media')->delete($path); }
                } catch (Throwable $cleanup) { report($cleanup); }
            }
            throw $e;
        }
        try { Cache::forget($this->cacheKey($token)); } catch (Throwable $e) { report($e); }
        return $count;
    }
}
