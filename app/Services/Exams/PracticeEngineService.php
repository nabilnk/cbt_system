<?php
namespace App\Services\Exams;

use App\Models\{ExamAttempt, ExamPracticeAnswer, ExamSession, User};
use Closure;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PracticeEngineService
{
    public function __construct(
        private readonly ExamAdmissionService $admission,
        private readonly ExamAttemptService $attempts,
        private readonly PracticeQuestionService $questions
    ) {
    }

    private function context(User $actor, int $session, string $browser, ?string $agent, Closure $callback): mixed
    {
        return $this->admission->withBoundGrant(
            $actor,
            $session,
            $browser,
            $agent,
            function (User $actor, ExamSession $session) use ($callback) {
                [$row, $attempt] = $this->attempts->resolve($actor, $session);
                return $callback($session, $row, $attempt);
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
    private function assertRevision(ExamAttempt $a, array $data): void
    {
        abort_unless((int) $data['revision'] === $a->practice_revision, 409, 'Jawaban telah berubah. Muat ulang halaman.');
    }
    private function active(ExamAttempt $a): void
    {
        abort_unless($a->status === ExamAttempt::PRACTICE && now('UTC') < $a->practice_deadline_at, 409, 'Waktu latihan telah berakhir atau latihan belum dimulai.');
    }
    private function projection(ExamSession $s, $row, ExamAttempt $a, bool $includeQuestions): array
    {
        $now = now('UTC');
        $open = $a->status === ExamAttempt::PRACTICE && $now < $a->practice_deadline_at;
        $out = [
            'attempt_id' => (int) $a->id,
            'session_id' => (int) $s->id,
            'title' => $row->examVersion->title,
            'status' => $a->status,
            'revision' => $a->practice_revision,
            'duration_minutes' => $row->practice_minutes,
            'main_minutes' => $row->main_minutes,
            'remaining_seconds' => $open ? max(0, $a->practice_deadline_at->getTimestamp() - $now->getTimestamp()) : 0,
            'deadline_at' => $a->practice_deadline_at?->toIso8601String(),
            'server_now' => $now->toIso8601String(),
            'finish_reason' => $a->practice_finish_reason,
            'expired' => $a->status === ExamAttempt::PRACTICE && !$open,
            'questions' => []
        ];
        if ($open && $includeQuestions) {
            $answers = ExamPracticeAnswer::query()->where('school_id', $a->school_id)->where('exam_attempt_id', $a->id)->get()->keyBy('question_version_id');
            foreach ($this->questions->versions($a) as $id => $v) {
                $out['questions'][] = $this->questions->project($v, $s->id, $answers->get($id)?->answer);
            }
        }
        return $out;
    }
    public function show(User $actor, int $session, string $browser, ?string $agent): array
    {
        return $this->context($actor, $session, $browser, $agent, fn($s, $row, $a) => $this->projection($s, $row, $a, true));
    }
    public function start(User $actor, int $session, string $browser, ?string $agent, array $input): array
    {
        $data = $this->input($input, ['attempt_id' => ['required', 'integer', 'min:1'], 'confirm' => ['accepted']]);

        return $this->context($actor, $session, $browser, $agent, function ($s, $row, $a) use ($data) {
            $this->assertId($a, $data);

            if ($a->status === ExamAttempt::PREPARED) {
                $this->questions->validateAll($this->questions->versions($a));

                // Recheck time AFTER validation. Reserve all remaining exams, including practice.
                $remaining = $s->exams()->where('position', '>=', $row->position)->get()->sum(fn($r) => $r->main_minutes + $r->practice_minutes);

                $now = now('UTC')->startOfSecond();

                if ($now->copy()->addMinutes($remaining) > $s->ends_at) {
                    throw ValidationException::withMessages(['session' => 'Waktu tersisa tidak cukup untuk seluruh ujian.']);
                }

                $a->status = ExamAttempt::PRACTICE;
                $a->practice_started_at = $now;
                $a->practice_deadline_at = $now->copy()->addMinutes($row->practice_minutes);
                $a->practice_revision = 1;
                $a->save();
            }

            // Retried start never resets the clock, even after completion.
            return $this->projection($s, $row, $a, false);
        });
    }
    public function save(User $actor, int $session, int $question, string $browser, ?string $agent, array $input): array
    {
        $data = $this->input($input, ['attempt_id' => ['required', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:0'], 'answer' => ['nullable']]);
        return $this->context($actor, $session, $browser, $agent, function ($s, $row, $a) use ($data, $question) {
            $this->assertId($a, $data);
            $this->active($a);
            $this->assertRevision($a, $data);
            $v = $this->questions->versions($a)[$question] ?? null;
            abort_unless($v, 404);
            $value = $this->questions->normalize($v, $data['answer'] ?? null);
            // Check again immediately before persistence; never save a response received after deadline.
            $this->active($a);
            $answer = ExamPracticeAnswer::query()->where('school_id', $a->school_id)->where('exam_attempt_id', $a->id)
                ->where('question_version_id', $question)->first() ?? new ExamPracticeAnswer();
            $answer->school_id = $a->school_id;
            $answer->exam_attempt_id = $a->id;
            $answer->question_version_id = $question;
            $answer->answer = $value;
            $answer->saved_at = now('UTC');
            $answer->save();
            $a->practice_revision++;
            $a->save();
            return ['revision' => $a->practice_revision];
        });
    }
    public function finish(User $actor, int $session, string $browser, ?string $agent, array $input): array
    {
        $data = $this->input($input, ['attempt_id' => ['required', 'integer', 'min:1'], 'revision' => ['required', 'integer', 'min:0'], 'confirm' => ['accepted']]);
        return $this->context($actor, $session, $browser, $agent, function ($s, $row, $a) use ($data) {
            $this->assertId($a, $data);
            if ($a->status === ExamAttempt::PRACTICE_COMPLETED)
                return $this->projection($s, $row, $a, false);
            abort_unless($a->status === ExamAttempt::PRACTICE, 409, 'Latihan harus dimulai terlebih dahulu.');
            $now = now('UTC')->startOfSecond();
            $expired = $now >= $a->practice_deadline_at;
            if (!$expired)
                $this->assertRevision($a, $data);
            $a->practice_finished_at = $expired ? $a->practice_deadline_at : $now;
            $a->practice_finish_reason = $expired ? 'timeout' : 'manual';
            $a->status = ExamAttempt::PRACTICE_COMPLETED;
            $a->practice_revision++;
            $a->save();
            return $this->projection($s, $row, $a, false);
        });
    }
    public function media(User $actor, int $session, int $question, int $media, string $browser, ?string $agent): StreamedResponse
    {
        return $this->context($actor, $session, $browser, $agent, function ($s, $row, $a) use ($question, $media) {
            $this->active($a);
            $v = $this->questions->versions($a)[$question] ?? null;
            abort_unless($v, 404);
            return $this->questions->media($v, $media);
        });
    }
}