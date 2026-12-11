<?php
namespace App\Services\Exams;
use App\Models\{ExamAttempt, ExamMainSyncReceipt, ExamSession, User};
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MainExamEngineService
{
    public function __construct(
        private readonly ExamAdmissionService $admission,
        private readonly ExamAttemptService $attempts,
        private readonly MainExamQuestionService $questions
    ) {
    }

    private function context(User $actor, int $session, string $browser, ?string $agent, Closure $callback): mixed
    {
        return $this->admission->withBoundGrant(
            $actor,
            $session,
            $browser,
            $agent,
            function (User $actor, ExamSession $s) use ($callback) {
                [$row, $a, $rows, $remaining] = $this->attempts->resolve($actor, $s);
                return $callback($s, $row, $a, $remaining);
            }
        );
    }
    private function input(array $input, array $rules): array
    {
        if (array_diff(array_keys($input), [...array_keys($rules), '_token']) !== []) {
            throw ValidationException::withMessages(['request' => 'Data permintaan tidak valid.']);
        }
        return Validator::make($input, $rules)->validate();
    }
    private function assertId(ExamAttempt $a, array $data): void
    {
        abort_unless((int) $data['attempt_id'] === (int) $a->id, 409, 'Attempt sudah berubah. Muat ulang halaman.');
    }
    private function active(ExamAttempt $a): void
    {
        abort_unless($a->status === ExamAttempt::IN_PROGRESS && now('UTC') < $a->main_deadline_at, 409, 'Ujian belum dimulai atau waktu telah berakhir.');
        abort_if($a->blocked_at !== null, 423, 'Akses ujian diblokir. Hubungi pengawas.');
    }
    private function position(ExamAttempt $a, $rows, ?int $position, string $mode): int
    {
        $pos = $position ?? $a->current_position;
        abort_unless($pos >= 1 && $pos <= $rows->count(), 404);
        abort_if($mode === 'sequential' && $pos !== $a->current_position, 409, 'Navigasi ujian ini harus berurutan tanpa kembali.');
        return $pos;
    }
    public function start(User $actor, int $session, string $browser, ?string $agent, array $input): array
    {
        $data = $this->input($input, ['attempt_id' => ['required', 'integer', 'min:1'], 'confirm' => ['accepted']]);
        return $this->context($actor, $session, $browser, $agent, function ($s, $row, $a, $remaining) use ($data) {
            $this->assertId($a, $data);
            if ($a->status === ExamAttempt::IN_PROGRESS) {
                abort_if($a->blocked_at !== null, 423, 'Akses ujian diblokir. Hubungi pengawas.');
                $this->questions->snapshot($a);
                return ['attempt_id' => (int) $a->id, 'position' => $a->current_position];
            }
            $skip = $row->practice_minutes === 0 && ($row->examVersion->practice_config['required'] ?? null) === false;
            abort_unless($skip ? $a->status === ExamAttempt::PREPARED : $a->status === ExamAttempt::PRACTICE_COMPLETED, 409, 'Selesaikan latihan terlebih dahulu.');
            // No timer starts until validation and snapshot creation succeed.
            $this->questions->create($a);
            $now = now('UTC')->startOfSecond();
            // Current practice has finished; reserve current main and all future main/practice durations.
            if ($now >= $s->ends_at || (!$s->isFlexible() && $now->copy()->addMinutes($remaining - $row->practice_minutes) > $s->ends_at)) {
                throw ValidationException::withMessages(['session' => 'Waktu tersisa tidak cukup untuk seluruh ujian.']);
            }
            // Admission holds the school lock, serializing starts across all sessions.
            $anotherMain = ExamAttempt::query()->where('school_id',$a->school_id)->where('student_id',$a->student_id)
                ->whereKeyNot($a->id)->where('status',ExamAttempt::IN_PROGRESS)->where('main_deadline_at','>',$now)->exists();
            abort_if($anotherMain, 409, 'Selesaikan ujian utama yang sedang berlangsung terlebih dahulu.');
            if ($skip) {
                $a->practice_started_at = $now;
                $a->practice_deadline_at = $now;
                $a->practice_finished_at = $now;
                $a->practice_finish_reason = 'skipped';
                $a->practice_revision = 2;
            }
            $a->main_started_at = $now;
            $a->main_deadline_at = $now->copy()->addMinutes($row->main_minutes);
            $a->status = ExamAttempt::IN_PROGRESS;
            $a->main_revision = 1;
            $a->current_position = 1;
            $a->save();
            return ['attempt_id' => (int) $a->id, 'position' => 1];
        });
    }
    public function show(User $actor, int $session, string $browser, ?string $agent, ?int $position = null): array
    {
        return $this->context($actor, $session, $browser, $agent, function ($s, $row, $a) use ($position) {
            abort_unless($a->status === ExamAttempt::IN_PROGRESS, 409, 'Ujian utama belum dimulai.');
            $rows = $this->questions->snapshot($a);
            $c = $this->questions->config($a);
            $pos = $this->position($a, $rows, $position, $c['navigation_mode']);
            $now = now('UTC');
            $open = $now < $a->main_deadline_at;
            $security = ExamSecurityService::state($a);
            $navigation = $rows->map(fn($q) => ['position' => $q->position, 'answered' => $q->answer !== null, 'flagged' => $q->flagged])->all();
            return [
                'attempt_id' => (int) $a->id,
                'session_id' => (int) $s->id,
                'title' => $row->examVersion->title,
                'revision' => $a->main_revision,
                'position' => $pos,
                'total' => $rows->count(),
                'answered' => count(array_filter($navigation, fn($q) => $q['answered'])),
                'navigation' => $navigation,
                'navigation_mode' => $c['navigation_mode'],
                'expired' => !$open,
                'duration_minutes' => $row->main_minutes,
                'remaining_seconds' => $open ? max(0, $a->main_deadline_at->getTimestamp() - $now->getTimestamp()) : 0,
                'deadline_at' => $a->main_deadline_at->toIso8601String(),
                'server_now' => $now->toIso8601String(),
                'security' => $security,
                'submit_threshold' => ExamSubmissionService::manualThreshold($a),
                'question' => ($open && !$security['blocked']) ? ($this->questions->project($rows[$pos - 1], $s->id) + ['flagged' => $rows[$pos - 1]->flagged]) : null
            ];
        });
    }
    public function save(User $actor, int $session, int $position, string $browser, ?string $agent, array $input): array
    {
        $data = $this->input($input, [
            'attempt_id' => ['required', 'integer', 'min:1'],
            'revision' => ['required', 'integer', 'min:1'],
            'answer' => ['nullable'],
            'action' => ['required', 'in:save,next']
        ]);
        return $this->context($actor, $session, $browser, $agent, function ($s, $row, $a) use ($position, $data) {
            $this->assertId($a, $data);
            $this->active($a);
            abort_unless((int) $data['revision'] === $a->main_revision, 409, 'Jawaban telah berubah. Muat ulang halaman.');
            $rows = $this->questions->snapshot($a);
            $c = $this->questions->config($a);
            $pos = $this->position($a, $rows, $position, $c['navigation_mode']);
            if ($data['action'] === 'next' && $pos === $rows->count()) {
                throw ValidationException::withMessages(['action' => 'Ini soal terakhir.']);
            }
            $q = $rows[$pos - 1];
            $answer = $this->questions->normalize($q, $data['answer'] ?? null);
            $this->active($a); // Deadline rechecked immediately before persistence.
            $q->answer = $answer;
            $q->saved_at = now('UTC');
            $q->save();
            $a->current_position = $data['action'] === 'next' ? $pos + 1 : $pos;
            $a->main_revision++;
            $a->save();
            return ['revision' => $a->main_revision, 'position' => $a->current_position];
        });
    }
    // The receipt is committed with the answer and revision under withBoundGrant's transaction.
    // An identical retry is checked before the revision/position guard, but never before authorization/deadline.
    public function sync(User $actor, int $session, int $position, string $browser, ?string $agent, array $input): array
    {
        $data = $this->input($input, [
            'attempt_id' => ['required', 'integer', 'min:1'],
            'revision' => ['required', 'integer', 'min:1'],
            'request_id' => ['required', 'string', 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D'],
            'answer' => ['present', 'nullable'],
            'flagged' => ['required', 'boolean'],
            'action' => ['required', 'in:save,next,go'],
            'target' => ['required_if:action,go', 'nullable', 'integer', 'min:1', 'max:200'],
        ]);
        if ($data['action'] !== 'go' && ($data['target'] ?? null) !== null) {
            throw ValidationException::withMessages(['target' => 'Tujuan perpindahan tidak valid.']);
        }
        return $this->context($actor, $session, $browser, $agent, function ($s, $row, $a) use ($position, $data) {
            $this->assertId($a, $data);
            $this->active($a);
            $payload = [
                'attempt_id' => (int) $data['attempt_id'],
                'revision' => (int) $data['revision'],
                'position' => $position,
                'answer' => $data['answer'],
                'flagged' => (bool) $data['flagged'],
                'action' => $data['action'],
                'target' => isset($data['target']) ? (int) $data['target'] : null
            ];
            // Sort object keys, preserve array order, including the submitted option list.
            // No raw answer is stored in the receipt. Use a keyed digest, not a public answer hash.
            $fingerprint = hash_hmac('sha256', json_encode($this->canonical($payload), JSON_THROW_ON_ERROR), (string) config('app.key'));
            $receipt = ExamMainSyncReceipt::query()->where('school_id', $a->school_id)
                ->where('exam_attempt_id', $a->id)->where('request_id', $data['request_id'])->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->fingerprint, $fingerprint), 409, 'Permintaan berbeda menggunakan referensi yang sama.');
                $this->active($a);
                return $receipt->ack + ['replayed' => true, 'current_revision' => $a->main_revision];
            }
            abort_unless((int) $data['revision'] === $a->main_revision, 409, 'Jawaban telah berubah. Muat ulang halaman.');
            $rows = $this->questions->snapshot($a);
            $c = $this->questions->config($a);
            $pos = $this->position($a, $rows, $position, $c['navigation_mode']);
            $destination = $pos;
            if ($data['action'] === 'next') {
                if ($pos === $rows->count())
                    throw ValidationException::withMessages(['action' => 'Ini soal terakhir.']);
                $destination = $pos + 1;
            } elseif ($data['action'] === 'go') {
                abort_unless($c['navigation_mode'] === 'free', 409, 'Navigasi ujian ini harus berurutan tanpa kembali.');
                $destination = (int) $data['target'];
                abort_unless($destination >= 1 && $destination <= $rows->count(), 404);
            }
            $q = $rows[$pos - 1];
            $answer = $this->questions->normalize($q, $data['answer']);
            $this->active($a);
            $q->answer = $answer;
            $q->flagged = (bool) $data['flagged'];
            $q->saved_at = now('UTC');
            $q->save();
            $a->current_position = $destination;
            $a->main_revision++;
            $a->save();
            $navigation = $rows->map(fn($r) => ['position' => $r->position, 'answered' => $r->answer !== null, 'flagged' => $r->flagged])->all();
            $ack = [
                'request_id' => $data['request_id'],
                'attempt_id' => (int) $a->id,
                'revision' => $a->main_revision,
                'position' => $destination,
                'answered' => count(array_filter($navigation, fn($r) => $r['answered'])),
                'question_position' => $pos,
                'question_answered' => $q->answer !== null,
                'question_flagged' => $q->flagged
            ];
            $receipt = new ExamMainSyncReceipt();
            $receipt->school_id = $a->school_id;
            $receipt->exam_attempt_id = $a->id;
            $receipt->request_id = $data['request_id'];
            $receipt->fingerprint = $fingerprint;
            $receipt->ack = $ack;
            $receipt->save();
            return $ack + ['replayed' => false, 'current_revision' => $a->main_revision];
        });
    }
    private function canonical(mixed $value): mixed
    {
        if (!is_array($value))
            return $value;
        if (!array_is_list($value))
            ksort($value, SORT_STRING);
        foreach ($value as $k => $v)
            $value[$k] = $this->canonical($v);
        return $value;
    }
    public function media(User $actor, int $session, int $question, int $media, string $browser, ?string $agent): StreamedResponse
    {
        return $this->context($actor, $session, $browser, $agent, function ($s, $row, $a) use ($question, $media) {
            $this->active($a);
            $rows = $this->questions->snapshot($a);
            $q = $rows->first(fn($r) => (int) $r->question_version_id === $question);
            abort_unless($q, 404);
            $this->position($a, $rows, $q->position, $this->questions->config($a)['navigation_mode']);
            return $this->questions->media($q, $media);
        });
    }
}
