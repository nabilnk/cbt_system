<?php
namespace App\Services\Exams;

use App\Models\{ExamAttempt, ExamSession, School, User};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;
use Throwable;

class ExamSubmissionService
{
    public function __construct(
        private readonly ExamAdmissionService $admission,
        private readonly ExamAttemptService $attempts,
        private readonly PracticeClock $practiceClock,
        private readonly MainExamClock $mainClock,
        private readonly MainExamQuestionService $mainQuestions
    ) {
    }

    private function utc(): void
    {
        abort_unless(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC', 503, 'Konfigurasi waktu server belum sesuai.');
    }

    // Uses only published config and immutable started/deadline data, never the client clock.
    public static function manualThreshold(ExamAttempt $a): int
    {
        $c = $a->examVersion->exam_config;
        $duration = $c['duration_minutes'] ?? null;
        $mode = $c['submit_mode'] ?? null;
        $minimum = $c['minimum_submit_minutes'] ?? null;
        abort_unless(is_int($duration) && $duration >= 1 && $duration <= 480
            && in_array($mode, ['flexible', 'minimum', 'blocking'], true)
            && ($mode === 'minimum' ? (is_int($minimum) && $minimum >= 1 && $minimum < $duration) : $minimum === null), 409, 'Aturan pengumpulan tidak konsisten.');
        $extra = (int) ($a->extra_minutes ?? 0);
        abort_unless($extra >= 0 && $extra <= 30, 409, 'Tambahan waktu tidak konsisten.');
        return match ($mode) { 'flexible' => ($duration + $extra) * 60, 'minimum' => ($duration + $extra - $minimum) * 60, 'blocking' => -1};
    }

    // Call only under the same school lock as answer writes, security reports and recovery.
    private function row(ExamAttempt $a, ExamSession $s)
    {
        abort_unless((int) $a->school_id === (int) $s->school_id && (int) $a->exam_session_id === (int) $s->id && $s->status === 'scheduled', 409, 'Referensi sesi tidak konsisten.');
        $row = $s->exams()->where('school_id', $s->school_id)->where('exam_version_id', $a->exam_version_id)->with('examVersion')->firstOrFail();
        $v = $row->examVersion;
        abort_unless((int) $v->school_id === (int) $s->school_id && $v->status === 'published' && $v->published_at !== null
            && $row->planned_revision === $a->planned_revision && $v->draft_revision === $a->planned_revision
            && ($v->exam_config['duration_minutes'] ?? null) === $row->main_minutes
            && ($v->practice_config['duration_minutes'] ?? null) === $row->practice_minutes, 409, 'Versi ujian tidak konsisten.');
        $a->setRelation('examVersion', $v);
        return $row;
    }

    private function finalizeMain(
        ExamAttempt $a,
        bool $automatic
    ): void {
        $this->mainQuestions->snapshot($a);

        $now = now('UTC')->startOfSecond();

        $automatic = $automatic
            || $now >= $a->main_deadline_at;

        $a->status = $automatic
            ? ExamAttempt::AUTO_SUBMITTED
            : ExamAttempt::SUBMITTED;

        $a->submitted_at = $automatic
            ? $a->main_deadline_at
            : $now;

        $a->main_revision++;

        $a->evaluation_status =
            ExamAttempt::EVALUATION_PENDING;

        $a->evaluated_at = null;
        $a->evaluation_error_code = null;

        // Preserve answers, flags, positions, receipts,
        // security history and blocked_at.
        $a->save();
    }

    private function ack(ExamAttempt $a): array
    {
        return ['attempt_id' => (int) $a->id, 'status' => $a->status, 'submitted_at' => $a->submitted_at->toIso8601String(), 'revision' => $a->main_revision];
    }

    public function submit(User $actor, int $session, string $browser, ?string $agent, array $input): array
    {
        $rules = [
            'attempt_id' => ['required', 'integer', 'min:1'],
            'revision' => ['required', 'integer', 'min:1'],
            'intent' => ['required', 'in:manual,timeout'],
            'confirm' => ['accepted']
        ];
        if (array_diff(array_keys($input), [...array_keys($rules), '_token']) !== [])
            throw ValidationException::withMessages(['request' => 'Data permintaan tidak valid.']);
        $d = Validator::make($input, $rules)->validate();
        return $this->admission->withBoundCompletion($actor, $session, $browser, $agent, function (User $actor, ExamSession $s) use ($d) {
            $a = ExamAttempt::query()->where('school_id', $actor->school_id)->where('exam_session_id', $s->id)
                ->where('student_id', $actor->id)->lockForUpdate()->findOrFail($d['attempt_id']);
            // Replay is a read of a specific terminal attempt, not an operation on the next one.
            if ($a->isSubmitted())
                return $this->ack($a);
            abort_unless($a->status === ExamAttempt::IN_PROGRESS, 409, 'Ujian utama belum dimulai.');
            $row = $this->row($a, $s);
            $this->practiceClock->assertState($a, $s, $row->practice_minutes);
            $this->mainClock->assertState($a, $s, $row->main_minutes);
            $now = now('UTC');
            $due = $now >= $a->main_deadline_at;
            if (!$due) {
                abort_unless($d['intent'] === 'manual', 409, 'Waktu ujian belum berakhir.');
                abort_if($a->blocked_at !== null, 423, 'Akses ujian diblokir. Hubungi pengawas.');
                abort_unless((int) $d['revision'] === $a->main_revision, 409, 'Jawaban telah berubah. Muat ulang halaman.');
                // Confirm this is the current exam, with no future attempt already created.
                [, $current] = $this->attempts->resolve($actor, $s);
                abort_unless((int) $current->id === (int) $a->id, 409, 'Urutan ujian tidak sesuai.');
                $threshold = self::manualThreshold($a);
                $now = now('UTC'); // recheck after resolver / config validation
                $due = $now >= $a->main_deadline_at;
                if (!$due && ($threshold < 0 || $a->main_deadline_at->getTimestamp() - $now->getTimestamp() > $threshold))
                    throw ValidationException::withMessages(['submit' => 'Waktu pengumpulan belum tersedia.']);
            }
            // Exact deadline wins over manual submit or stale revisions. No new answer is accepted here.
            $this->finalizeMain($a, $due);
            return $this->ack($a);
        });
    }

    // Scheduled command only, no public endpoint. No live student, license, token or browser required.
    public function finalizeDue(int $schoolId, int $attemptId): ?string
    {
        $this->utc();
        return DB::transaction(function () use ($schoolId, $attemptId) {
            School::query()->lockForUpdate()->findOrFail($schoolId);
            $a = ExamAttempt::query()->where('school_id', $schoolId)->lockForUpdate()->findOrFail($attemptId);
            if (!in_array($a->status, [ExamAttempt::PRACTICE, ExamAttempt::IN_PROGRESS], true))
                return null;
            $deadline = $a->status === ExamAttempt::PRACTICE ? $a->practice_deadline_at : $a->main_deadline_at;
            abort_unless($deadline, 409, 'Deadline attempt aktif tidak tersedia.');
            if (now('UTC') < $deadline)
                return null;
            $s = ExamSession::query()->where('school_id', $schoolId)->lockForUpdate()->findOrFail($a->exam_session_id);
            if (!$s->participants()->where('school_id',$schoolId)->where('student_id',$a->student_id)->exists()) {
                return null;
            }
            $row = $this->row($a, $s);
            $this->practiceClock->assertState($a, $s, $row->practice_minutes);
            $this->mainClock->assertState($a, $s, $row->main_minutes);
            if ($a->status === ExamAttempt::PRACTICE) {
                $a->practice_finished_at = $a->practice_deadline_at;
                $a->practice_finish_reason = 'timeout';
                $a->status = ExamAttempt::PRACTICE_COMPLETED;
                $a->practice_revision++;
                $a->save();
                return 'practice';
            }
            $this->finalizeMain($a, true);
            return 'main';
        }, 3);
    }

    public function sweep(): array
    {
        $this->utc();
        $cutoff = now('UTC')->format('Y-m-d H:i:s');
        $counts = ['main' => 0, 'practice' => 0, 'failed' => 0];
        // Keep transactions short, one attempt per school lock. A bad row does not starve later rows.
        ExamAttempt::query()->select(['id', 'school_id'])->where(function ($q) use ($cutoff) {
            $q->where(fn($r) => $r->where('status', ExamAttempt::IN_PROGRESS)
                ->where(fn($d) => $d->whereNull('main_deadline_at')->orWhere('main_deadline_at', '<=', $cutoff)))
                ->orWhere(fn($r) => $r->where('status', ExamAttempt::PRACTICE)
                    ->where(fn($d) => $d->whereNull('practice_deadline_at')->orWhere('practice_deadline_at', '<=', $cutoff)));
        })->chunkById(100, function ($rows) use (&$counts) {
            foreach ($rows as $r) {
                try {
                    $result = $this->finalizeDue((int) $r->school_id, (int) $r->id);
                    if ($result !== null)
                        $counts[$result]++;
                } catch (Throwable $e) {
                    $counts['failed']++;
                    report($e);
                }
            }
        });
        return $counts;
    }

    public function progress(User $actor, int $session, string $browser, ?string $agent): array
    {
        return $this->admission->withBoundCompletion($actor, $session, $browser, $agent, function (User $actor, ExamSession $s) {
            $rows = $s->exams()->with('examVersion')->get();
            $attempts = ExamAttempt::query()->where('school_id', $actor->school_id)->where('exam_session_id', $s->id)
                ->where('student_id', $actor->id)->get()->keyBy('exam_version_id');
            $now = now('UTC');
            $open = $now >= $s->starts_at && $now < $s->ends_at;
            $current = null;
            $list = [];
            $remaining = 0;
            foreach ($rows as $row) {
                $a = $attempts->pull($row->exam_version_id);
                if ($a)
                    abort_unless($a->planned_revision === $row->planned_revision, 409, 'Versi attempt tidak sesuai jadwal.');
                $terminal = $a?->isSubmitted() ?? false;
                if ($current !== null)
                    abort_if($a !== null, 409, 'Urutan attempt tidak sesuai jadwal.');
                if (!$terminal) {
                    $remaining += $row->main_minutes + $row->practice_minutes;
                    if ($current === null)
                        $current = [
                            'attempt_id' => $a ? (int) $a->id : null,
                            'revision' => $a?->main_revision,
                            'status' => $a?->status ?? 'not_started',
                            'due' => $a?->status === ExamAttempt::IN_PROGRESS && $a->main_deadline_at && $now >= $a->main_deadline_at
                        ];
                }
                $list[] = [
                    'position' => $row->position,
                    'title' => $row->examVersion->title,
                    'status' => $a?->status ?? 'not_started',
                    'submitted_at' => $terminal ? $a->submitted_at->setTimezone($s->timezone)->format('d/m/Y H:i:s') : null
                ];
            }
            abort_if($attempts->isNotEmpty() || $rows->isEmpty(), 409, 'Referensi attempt tidak sesuai jadwal.');
            $canPrepare = $open && $current !== null && $current['attempt_id'] === null
                && ($s->isFlexible() || $now->copy()->addMinutes($remaining) <= $s->ends_at);
            $eligibilityBlocked = false;
            if ($open && $current !== null && in_array($current['status'], ['not_started', 'prepared'], true)) {
                try {
                    $this->admission->assertPreAttemptEligibility($actor, $s);
                } catch (ValidationException $e) {
                    $eligibilityBlocked = true;
                    $canPrepare = false;
                }
            }
            return [
                'session_id' => (int) $s->id,
                'name' => $s->name,
                'timezone' => $s->timezone,
                'exams' => $list,
                'current' => $current,
                'complete' => $current === null,
                'open' => $open,
                'can_prepare' => $canPrepare,
                'eligibility_blocked' => $eligibilityBlocked
            ];
        });
    }
}
