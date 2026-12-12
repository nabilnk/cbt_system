<?php

namespace App\Services\Exams;

use App\Models\{ExamSession, ExamSessionAdmission, ExamSessionParticipant, School, User};
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\{DB, Hash};
use Illuminate\Validation\ValidationException;

class ExamAdmissionService
{
    public function __construct(private readonly ExamReadinessService $readiness)
    {
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->isStudent() && $actor->canAccessSchool(), 403);
        // Keep the UTC persistence contract of Phase 4. Fail closed if misconfigured.
        abort_unless(
            config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC',
            503,
            'Konfigurasi waktu server belum sesuai. Hubungi administrator.'
        );
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function mutate(User $actor, Closure $callback): mixed
    {
        $this->authorize($actor);
        return DB::transaction(function () use ($actor, $callback) {
            $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
            $fresh = $school->users()->findOrFail($actor->id);
            $fresh->setRelation('school', $school);
            $this->authorize($fresh);
            return $callback($fresh);
        }, 3);
    }

    private function sessions(User $actor): Builder
    {
        $this->authorize($actor);
        return ExamSession::query()->where('school_id', $actor->school_id)
            ->where('status', 'scheduled')
            ->whereHas('participants', fn($q) => $q
                ->where('school_id', $actor->school_id)->where('student_id', $actor->id));
    }

    private function grants(User $actor): Builder
    {
        return ExamSessionAdmission::query()->where('school_id', $actor->school_id)
            ->where('student_id', $actor->id);
    }

    private function browserHash(string $browserSessionId): string
    {
        $key = (string) config('app.key');
        abort_unless(
            $key !== '' && strlen($browserSessionId) >= 32,
            503,
            'Sesi browser tidak tersedia. Hubungi administrator.'
        );
        return hash_hmac('sha256', $browserSessionId, $key);
    }

    private function desktop(?string $agent): void
    {
        // Best-effort compatibility check, NOT proof of a physical device.
        if (!$agent || preg_match('/Android|iPhone|iPad|iPod|Mobile|Windows Phone|BlackBerry|Opera Mini|Silk\/|Kindle/i', $agent)) {
            $this->invalid('device', 'Gunakan komputer atau laptop dengan browser desktop.');
        }
    }

    private function window(ExamSession $session): string
    {
        $now = now('UTC');
        if ($now < $session->starts_at)
            return 'upcoming';
        if ($now >= $session->ends_at)
            return 'ended';
        return 'open';
    }

    // Explicit projection: never serialize ExamVersion, QuestionVersion, or token/hash to students.
    private function summary(ExamSession $session): array
    {
        return [
            'id' => (int) $session->id,
            'code' => $session->code,
            'name' => $session->name,
            'period' => $session->period->name,
            'timezone' => $session->timezone,
            'starts_at' => $session->starts_at->setTimezone($session->timezone)->format('d/m/Y H:i'),
            'ends_at' => $session->ends_at->setTimezone($session->timezone)->format('d/m/Y H:i'),
            'state' => $this->window($session),
        ];
    }

    public function listing(User $actor, ?string $browserSessionId = null): LengthAwarePaginator
    {
        $page = $this->sessions($actor)->with('period')->withCount('exams')
            ->orderByDesc('starts_at')->orderByDesc('id')->paginate(10);
        $attempts = \App\Models\ExamAttempt::query()->where('school_id',$actor->school_id)->where('student_id',$actor->id)
            ->whereIn('exam_session_id',$page->getCollection()->modelKeys())
            ->with(['examVersion'=>fn($q)=>$q->where('school_id',$actor->school_id)->select('id','title','exam_config')])
            ->get(['id','exam_version_id','exam_session_id','status','submitted_at','main_deadline_at','practice_deadline_at','blocked_at'])->groupBy('exam_session_id');
        $grants=$browserSessionId===null ? collect() : $this->grants($actor)
            ->whereIn('exam_session_id',$page->getCollection()->modelKeys())->pluck('browser_hash','exam_session_id');
        $binding=$browserSessionId===null ? null : $this->browserHash($browserSessionId);
        return $page->through(function (ExamSession $session) use ($attempts,$grants,$binding) {
            $summary = $this->summary($session);
            $rows = $attempts->get($session->id, collect());
            $now = now('UTC');
            $activeMain=($summary['state']==='open' || $session->isFlexible())
                && $rows->contains(fn($a)=>$a->status==='in_progress' && $a->main_deadline_at>$now);
            $activePractice=$summary['state']==='open' && $rows->contains(fn($a)=>
                ($a->status==='practice' && $a->practice_deadline_at>$now) || $a->status==='practice_completed');
            $active=$activeMain || $activePractice;
            $completed = $session->exams_count > 0 && $rows->filter(fn ($a) => $a->isSubmitted())->count() === $session->exams_count;
            $blocked=$active && $rows->contains(fn($a)=>$a->status==='in_progress'
                && $a->main_deadline_at>$now && $a->blocked_at!==null);
            $grant=$grants->get($session->id);
            $admission=$grant===null?'none':(hash_equals($grant,$binding)?'authorized':'other_browser');
            $results=$rows->filter(fn($a)=>$a->isSubmitted())->map(fn($a)=>[
                'id'=>(int)$a->id, 'title'=>$a->examVersion?->title??'Ujian',
                'enabled'=>in_array($a->examVersion?->exam_config['show_result']??null,[true,1,'1'],true),
            ])->values()->all();
            $awaitingFinalization=$rows->contains(fn($a)=>$a->status==='in_progress' && $a->main_deadline_at <= $now);
            return $summary + ['category'=>$completed?'completed':($blocked?'blocked':($active?'active':($awaitingFinalization?'finishing':$summary['state']))),
                'admission'=>$admission,'results'=>$results,'resume'=>$activeMain?'main':($activePractice?'attempt':'preparation')];
        });
    }

    public function detail(User $actor, int $id, string $browserSessionId): array
    {
        $session = $this->sessions($actor)->with(['period', 'exams.examVersion'])->findOrFail($id);
        $grant = $this->grants($actor)->where('exam_session_id', $id)->first();
        $state = !$grant ? 'none' : (hash_equals(
            $grant->browser_hash,
            $this->browserHash($browserSessionId)
        ) ? 'authorized' : 'other_browser');
        $exams = $session->exams->map(fn($row) => [
            'position' => $row->position,
            'title' => $row->examVersion->title,
            'main_minutes' => $row->main_minutes,
            'practice_minutes' => $row->practice_minutes,
        ])->all();
        $activeAttempts = \App\Models\ExamAttempt::query()
            ->where('school_id', $actor->school_id)->where('exam_session_id', $id)->where('student_id', $actor->id)
            ->whereIn('status',['in_progress','practice','practice_completed'])->get(['status','main_deadline_at','practice_deadline_at']);
        $now = now('UTC');
        $open = $this->window($session) === 'open';
        $activeMain = ($open || $session->isFlexible()) && $activeAttempts->contains(fn ($a) =>
            $a->status === 'in_progress' && $a->main_deadline_at > $now);
        $activePractice = $open && $activeAttempts->contains(fn ($a) =>
            ($a->status === 'practice' && $a->practice_deadline_at > $now) || $a->status === 'practice_completed');
        return $this->summary($session) + ['admission' => $state, 'exams' => $exams,
            'active_main' => $activeMain, 'active_practice' => $activePractice];
    }

    // School lock required. Mutable eligibility may be skipped ONLY for a started attempt.
    private function eligible(User $actor, ExamSession $session, bool $continuing = false, bool $mainStarted = false): int
    {
        if ($this->window($session) !== 'open' && !($session->isFlexible() && $mainStarted)) {
            $this->invalid('session', 'Sesi belum dimulai atau sudah berakhir.');
        }
        $period = $session->period()->with('semester')->firstOrFail();
        $startDate = $session->starts_at->setTimezone($session->timezone)->format('Y-m-d');
        $lastDate = $session->ends_at->subSecond()->setTimezone($session->timezone)->format('Y-m-d');
        if (
            !$continuing && ($period->isArchived() || $startDate < $period->starts_on->format('Y-m-d') ||
                $lastDate > $period->ends_on->format('Y-m-d') ||
                !$period->datesFitCalendar($startDate, $lastDate))
        ) {
            $this->invalid('session', 'Periode sesi tidak lagi tersedia.');
        }
        if (!$continuing) {
            $this->readiness->assertLicense(
                $actor,
                $session->ends_at->subSecond()->setTimezone($actor->school->timezone)->format('Y-m-d')
            );
        }

        $participant = ExamSessionParticipant::query()->where('school_id', $actor->school_id)
            ->where('exam_session_id', $session->id)->where('student_id', $actor->id)->whereNull('withdrawn_at')->firstOrFail();
        $class = (int) $participant->school_class_id;
        if ($period->isIndependent() ? $participant->school_class_id !== null
            : !$session->targetClasses()->where('school_classes.id', $class)->exists()) {
            $this->invalid('enrollment', 'Data kelas peserta tidak sesuai jadwal.');
        }
        if (!$continuing) {
            $current = DB::table('student_enrollments as e')->join('school_classes as c', function ($join) {
                $join->on('c.id', '=', 'e.school_class_id')->on('c.school_id', '=', 'e.school_id');
            })->where('e.school_id', $actor->school_id)->where('e.student_id', $actor->id)
                ->where('e.academic_year_id', $period->academic_year_id)->where('c.academic_year_id', $period->academic_year_id)
                ->where('e.school_class_id', $class)->where('e.current_slot', 1)->whereNull('e.ended_at')
                ->where('c.is_active', true)->exists();
            if (!$period->isIndependent() && !$current) {
                $this->invalid('enrollment', 'Data kelas peserta berubah. Hubungi administrator.');
            }
            if (
                !$session->supervisors()->where('users.school_id', $actor->school_id)
                    ->where('users.role', 'teacher')->where('users.is_active', true)->exists()
            ) {
                $this->invalid('session', 'Belum tersedia pengawas aktif untuk sesi ini.');
            }
        }

        $rows = $session->exams()->with('examVersion.examPackage.subject')->get();
        if ($rows->isEmpty() || $rows->count() > ExamSessionService::MAX_EXAMS) {
            $this->invalid('session', 'Daftar ujian sesi tidak tersedia.');
        }
        $minutes = 0;
        $packages = [];
        foreach ($rows as $index => $row) {
            $v = $row->examVersion;
            $p = $v?->examPackage;
            if (
                !$p || (int) $v->school_id !== (int) $actor->school_id ||
                (int) $p->school_id !== (int) $actor->school_id ||
                (int) $p->exam_period_id !== (int) $period->id || !$p->subject ||
                (int) $p->subject->school_id !== (int) $actor->school_id ||
                (!$continuing && !$p->subject->is_active) ||
                $v->status !== 'published' || $v->published_at === null ||
                $row->planned_revision !== $v->draft_revision || $row->position !== $index + 1 ||
                in_array((int) $p->id, $packages, true) ||
                (!$period->isIndependent() && !$v->targetClasses()->where('school_classes.id', $class)->exists()) ||
                ($v->exam_config['schema_version'] ?? null) !== 1 ||
                ($v->exam_config['duration_minutes'] ?? null) !== $row->main_minutes ||
                ($v->practice_config['schema_version'] ?? null) !== 1 ||
                !is_bool($v->practice_config['required'] ?? null) ||
                ($v->practice_config['duration_minutes'] ?? null) !== $row->practice_minutes ||
                $row->main_minutes < 1 || $row->main_minutes > 480 ||
                ($v->practice_config['required'] ? ($row->practice_minutes < 1 || $row->practice_minutes > 60 || !$v->practiceAssignments()->exists()) : ($row->practice_minutes !== 0 || $v->practiceAssignments()->exists())) ||
                !$v->questionAssignments()->exists()
            ) {
                $this->invalid('session', 'Versi atau konfigurasi ujian tidak lagi sesuai jadwal.');
            }
            $packages[] = (int) $p->id;
            $minutes += $row->main_minutes + $row->practice_minutes;
        }
        if (!$session->isFlexible() && $session->starts_at->addMinutes($minutes) > $session->ends_at) {
            $this->invalid('session', 'Alokasi jadwal sesi tidak mencukupi.');
        }
        return $minutes;
    }

    // Called only inside the school transaction after checking grant (or by authorized staff recovery).
    // A prepared row or a fabricated status without valid timer fields never grants continuation.
    private function continuationEligible(User $actor, ExamSession $session): int
    {
        $rows = $session->exams()->with('examVersion')->get();
        $attempts = \App\Models\ExamAttempt::query()->where('school_id', $actor->school_id)
            ->where('exam_session_id', $session->id)->where('student_id', $actor->id)
            ->lockForUpdate()->get()->keyBy('exam_version_id');
        $current = null;
        $found = false;
        foreach ($rows as $row) {
            $a = $attempts->pull($row->exam_version_id);
            if ($a)
                abort_unless($a->planned_revision === $row->planned_revision, 409, 'Versi attempt tidak sesuai jadwal.');
            if (!$found && $a?->isSubmitted())
                continue;
            if ($found) {
                abort_if($a !== null, 409, 'Urutan attempt tidak sesuai jadwal.');
                continue;
            }
            $found = true;
            if ($a && in_array($a->status, ['practice', 'practice_completed', 'in_progress'], true)) {
                app(PracticeClock::class)->assertState($a, $session, $row->practice_minutes);
                app(MainExamClock::class)->assertState($a, $session, $row->main_minutes);
                $current = $a;
            }
        }
        abort_if($attempts->isNotEmpty(), 409, 'Referensi attempt tidak sesuai jadwal.');
        return $this->eligible($actor, $session, $current !== null, $current?->main_started_at !== null);
    }

    // Internal, staff recovery approval already holds the school lock.
    public function assertRecoveryEligibility(User $actor, ExamSession $session): int
    {
        $this->authorize($actor);
        $this->sessions($actor)->whereKey($session->id)->firstOrFail();
        $grant = $this->grants($actor)->where('exam_session_id', $session->id)->lockForUpdate()->firstOrFail();
        return $this->continuationEligible($actor, $session);
    }

    public function admit(User $actor, int $id, string $browserSessionId, mixed $token, ?string $agent): ExamSessionAdmission
    {
        return $this->mutate($actor, function (User $actor) use ($id, $browserSessionId, $token, $agent) {
            $session = $this->sessions($actor)->lockForUpdate()->findOrFail($id);
            $hash = $this->browserHash($browserSessionId);
            $this->desktop($agent);
            $minutes = $this->eligible($actor, $session);
            $existing = $this->grants($actor)->where('exam_session_id', $id)->lockForUpdate()->first();
            if ($existing) {
                abort_unless(
                    hash_equals($existing->browser_hash, $hash),
                    409,
                    'Sesi telah diotorisasi pada browser lain. Hubungi pengawas.'
                );
                // Same browser retry: do not re-check a rotated or expired token.
                return $existing;
            }
            $now = now('UTC');
            if (!$session->isFlexible() && $now->copy()->addMinutes($minutes) > $session->ends_at) {
                $this->invalid('session', 'Waktu tersisa tidak cukup untuk seluruh latihan dan ujian.');
            }
            $another = !$session->isFlexible() && $this->grants($actor)->where('exam_session_id', '!=', $id)
                ->whereHas('session', fn($q) => $q->where('school_id', $actor->school_id)
                    ->where('status', 'scheduled')->where('timing_mode', 'scheduled')
                    ->where('starts_at', '<=', $now)->where('ends_at', '>', $now))->exists();
            abort_if($another, 409, 'Anda masih memiliki akses pada sesi lain yang sedang berlangsung.');
            $normalized = is_string($token) ? strtoupper(trim($token)) : '';
            if (
                !preg_match('/\A[0-9A-F]{12}\z/', $normalized) || !$session->token_hash ||
                !$session->token_valid_from || !$session->token_expires_at ||
                $session->token_valid_from < $session->starts_at || $session->token_expires_at > $session->ends_at ||
                $session->token_expires_at <= $session->token_valid_from ||
                $now < $session->token_valid_from || $now >= $session->token_expires_at ||
                !Hash::check($normalized, $session->token_hash)
            ) {
                $this->invalid('token', 'Token tidak valid atau sudah tidak berlaku.');
            }
            $grant = new ExamSessionAdmission();
            $grant->school_id = $actor->school_id;
            $grant->exam_session_id = $session->id;
            $grant->student_id = $actor->id;
            $grant->browser_hash = $hash;
            $grant->admitted_at = $now;
            $grant->save();
            return $grant;
        });
    }

    // Internal service contract: caller must already hold the school lock.
    public function assertPreAttemptEligibility(User $actor, ExamSession $session): int
    {
        $this->authorize($actor);
        abort_unless((int) $session->school_id === (int) $actor->school_id && $session->status === 'scheduled', 404);
        return $this->eligible($actor, $session);
    }

    // Both admission context variants acquire the same school lock used by admit().
    private function withGrant(
        User $actor,
        int $id,
        string $browserSessionId,
        ?string $agent,
        bool $bound,
        Closure $callback
    ): mixed {
        return $this->mutate($actor, function (User $actor) use ($id, $browserSessionId, $agent, $bound, $callback) {
            $session = $this->sessions($actor)->lockForUpdate()->findOrFail($id);
            $grant = $this->grants($actor)->where('exam_session_id', $id)->lockForUpdate()->first();
            abort_unless($grant, 403, 'Anda belum memiliki akses sesi.');
            $hash = $this->browserHash($browserSessionId);
            $same = hash_equals($grant->browser_hash, $hash);
            if ($bound)
                abort_unless($same, 403, 'Akses tidak terikat pada browser ini.');
            else
                abort_if($same, 409, 'Browser ini sudah memiliki akses sesi.');
            $this->desktop($agent);
            $minutes = $this->continuationEligible($actor, $session);
            return $callback($actor, $session, $grant, $hash, $minutes);
        });
    }

    public function withBoundGrant(User $actor, int $id, string $browserSessionId, ?string $agent, Closure $callback): mixed
    {
        return $this->withGrant($actor, $id, $browserSessionId, $agent, true, $callback);
    }

    // Only recovery requests/status may use this method. Never use it for question/answer access.
    public function withRecoveryCandidate(User $actor, int $id, string $browserSessionId, ?string $agent, Closure $callback): mixed
    {
        return $this->withGrant($actor, $id, $browserSessionId, $agent, false, $callback);
    }

    // Completion-only context: immutable enrollment/grant, even after the time window closes.
    // NEVER use this for delivering questions, starting attempts, saving answers or recovery.
    public function withBoundCompletion(User $actor, int $id, string $browserSessionId, ?string $agent, Closure $callback): mixed
    {
        return $this->mutate($actor, function (User $actor) use ($id, $browserSessionId, $agent, $callback) {
            $session = $this->sessions($actor)->lockForUpdate()->findOrFail($id);
            $grant = $this->grants($actor)->where('exam_session_id', $id)->lockForUpdate()->first();
            abort_unless($grant && hash_equals($grant->browser_hash, $this->browserHash($browserSessionId)), 403, 'Akses tidak terikat pada browser ini.');
            $this->desktop($agent);
            return $callback($actor, $session);
        });
    }

    public function preparation(User $actor, int $id, string $browserSessionId, ?string $agent): array
    {
        return $this->mutate($actor, function (User $actor) use ($id, $browserSessionId, $agent) {
            $session = $this->sessions($actor)->lockForUpdate()->findOrFail($id);
            $grant = $this->grants($actor)->where('exam_session_id', $id)->first();
            abort_unless(
                $grant && hash_equals($grant->browser_hash, $this->browserHash($browserSessionId)),
                403,
                'Anda belum memiliki akses pada browser ini.'
            );
            $this->desktop($agent);
            $this->continuationEligible($actor, $session);
            $completed = DB::table('exam_attempts')->where('school_id', $actor->school_id)
                ->where('exam_session_id', $session->id)->where('student_id', $actor->id)
                ->whereIn('status', ['submitted', 'auto_submitted'])->whereNotNull('submitted_at')->pluck('exam_version_id');
            $first = $session->exams()->whereNotIn('exam_version_id', $completed)->with('examVersion')->first();
            if (!$first)
                return $this->summary($session) + ['all_completed' => true];
            return $this->summary($session) + [
                'title' => $first->examVersion->title,
                'main_minutes' => $first->main_minutes,
                'practice_minutes' => $first->practice_minutes,
                'instructions' => (string) ($first->examVersion->practice_config['instructions'] ?? ''),
            ];
        });
    }
}
