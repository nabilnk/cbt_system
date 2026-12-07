<?php

namespace App\Services\Exams;

use App\Models\{ExamPeriod, ExamSession, ExamVersion, School, SchoolClass, User};
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, Hash, Validator};
use Illuminate\Validation\ValidationException;

class ExamSessionService
{
    public const MAX_EXAMS = 10;
    public const MAX_PARTICIPANTS = 500;
    public function __construct(
        private readonly ExamFoundationService $foundation,
        private readonly ExamQuestionService $questions,
        private readonly ExamReadinessService $readiness
    ) {
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public function sessions(User $actor): Builder
    {
        // Reuse the same Admin authorization and school context as exam foundation.
        $this->foundation->periods($actor);
        return ExamSession::query()->where('school_id', $actor->school_id);
    }
    private function mutate(User $actor, Closure $operation): mixed
    {
        $this->sessions($actor);
        return DB::transaction(function () use ($actor, $operation) {
            $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
            $fresh = $school->users()->findOrFail($actor->id);
            $fresh->setRelation('school', $school);
            $this->sessions($fresh);
            return $operation($fresh);
        }, 3);
    }
    public function find(User $actor, int $id): ExamSession
    {
        return $this->sessions($actor)->with([
            'period',
            'exams.examVersion.examPackage.subject',
            'targetClasses',
            'supervisors',
            'participants.student',
            'participants.schoolClass'
        ])->findOrFail($id);
    }
    private function period(User $actor, int $id): ExamPeriod
    {
        $p = $this->foundation->periods($actor)->with('semester')->findOrFail($id);
        if (
            $p->isArchived() || $p->starts_on->format('Y-m-d') < $p->semester->starts_on->format('Y-m-d') ||
            $p->ends_on->format('Y-m-d') > $p->semester->ends_on->format('Y-m-d')
        ) {
            $this->invalid('exam_period_id', 'Periode tidak tersedia atau berada di luar semester.');
        }
        return $p;
    }
    public function choices(User $actor, ExamPeriod $period): array
    {
        $period = $this->period($actor, $period->id);
        $versions = ExamVersion::query()->where('school_id', $actor->school_id)
            ->whereHas('examPackage', fn($q) => $q->where('exam_period_id', $period->id)
                ->whereHas('subject', fn($s) => $s->where('is_active', true)))
            ->whereNotNull('exam_config')->whereNotNull('practice_config')
            ->whereHas('questionAssignments')->where(fn($q) => $q->whereHas('practiceAssignments')->orWhere('practice_config->required', false))
            ->where(fn($q) => $q->where(fn($d) => $d->where('status', 'draft')->whereNull('published_at'))
                ->orWhere(fn($p) => $p->where('status', 'published')->whereNotNull('published_at')))
            ->with('examPackage.subject')->orderBy('title')->orderBy('id')->get();
        return [
            'versions' => $versions,
            'classes' => SchoolClass::query()->where('school_id', $actor->school_id)
                ->where('academic_year_id', $period->academic_year_id)->where('is_active', true)->orderBy('grade')->orderBy('name')->get(),
            'roster' => $this->activeRoster($actor, $period)->orderBy('u.name')->orderBy('u.id')
                ->get(['e.student_id', 'e.school_class_id', 'u.name', 'u.nisn']),
            'teachers' => User::query()->where('school_id', $actor->school_id)->where('role', 'teacher')
                ->where('is_active', true)->orderBy('name')->get(),
        ];
    }
    private function strictFields(array $input, array $allowed): void
    {
        $unknown = array_diff(array_keys($input), array_merge($allowed, ['_token', '_method']));
        if ($unknown !== [])
            throw ValidationException::withMessages(array_fill_keys($unknown, 'Field tidak dapat diubah.'));
    }
    private function timezone(string $name): DateTimeZone
    {
        if (!in_array($name, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)) {
            $this->invalid('starts_at', 'Zona waktu sekolah tidak valid.');
        }
        return new DateTimeZone($name);
    }
    // Reject nonexistent and ambiguous wall-clock minutes, rather than silently shifting DST times.
    private function localDate(string $value, DateTimeZone $tz, string $field): DateTimeImmutable
    {
        $wall = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('UTC'));
        if (!$wall || $wall->format('Y-m-d\TH:i') !== $value)
            $this->invalid($field, 'Tanggal dan waktu tidak valid.');
        $t = $wall->getTimestamp();
        $offsets = array_unique(array_column($tz->getTransitions($t - 172800, $t + 172800) ?: [], 'offset'));
        $matches = [];
        foreach ($offsets as $offset) {
            $candidate = (new DateTimeImmutable('@' . ($t - $offset)))->setTimezone($tz);
            if ($candidate->format('Y-m-d\TH:i') === $value)
                $matches[] = $candidate;
        }
        if (count($matches) !== 1)
            $this->invalid($field, 'Waktu lokal tidak tersedia atau ambigu.');
        return $matches[0];
    }
    private function dates(ExamPeriod $period, string $zone, array $data): array
    {
        $tz = $this->timezone($zone);
        $start = $this->localDate($data['starts_at'], $tz, 'starts_at');
        $end = $this->localDate($data['ends_at'], $tz, 'ends_at');
        $first = new DateTimeImmutable($period->starts_on->format('Y-m-d') . ' 00:00:00', $tz);
        $last = (new DateTimeImmutable($period->ends_on->format('Y-m-d') . ' 00:00:00', $tz))->modify('+1 day');
        $seconds = $end->getTimestamp() - $start->getTimestamp();
        if ($start < $first || $end > $last || $seconds <= 0 || $seconds > 86400) {
            $this->invalid('ends_at', 'Jadwal harus berada dalam periode, dengan durasi positif maksimal 24 jam.');
        }
        $utc = new DateTimeZone('UTC');
        return [$start->setTimezone($utc)->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s'), intdiv($seconds, 60)];
    }
    private function refs(array $refs): array
    {
        $out = [];
        foreach ($refs as $ref) {
            [$id, $revision] = explode(':', $ref, 2);
            if (isset($out[(int) $id]))
                $this->invalid('version_refs', 'Versi paket tidak boleh duplikat.');
            $out[(int) $id] = (int) $revision;
        }
        return $out;
    }
    private function activeRoster(User $actor, ExamPeriod $period): \Illuminate\Database\Query\Builder
    {
        return DB::table('student_enrollments as e')->join('users as u', function ($join) {
            $join->on('u.id', '=', 'e.student_id')->on('u.school_id', '=', 'e.school_id');
        })->join('school_classes as c', function ($join) {
            $join->on('c.id', '=', 'e.school_class_id')->on('c.school_id', '=', 'e.school_id');
        })->where('e.school_id', $actor->school_id)->where('e.academic_year_id', $period->academic_year_id)
            ->where('e.current_slot', 1)->whereNull('e.ended_at')->where('c.is_active', true)
            ->where('c.academic_year_id', $period->academic_year_id)->where('u.role', 'student')->where('u.is_active', true);
    }
    private function plan(User $actor, ExamPeriod $period, array $data, int $minutes): array
    {
        $refs = $this->refs($data['version_refs']);
        $versions = ExamVersion::query()->where('school_id', $actor->school_id)
            ->whereIn('id', array_keys($refs))->with('examPackage.subject')->get()->keyBy('id');
        $classIds = array_map('intval', $data['class_ids']);
        $teachers = array_map('intval', $data['supervisor_ids']);
        if (count($classIds) !== count(array_unique($classIds)) || count($teachers) !== count(array_unique($teachers))) {
            $this->invalid('class_ids', 'Kelas dan pengawas tidak boleh duplikat.');
        }
        if (
            SchoolClass::query()->where('school_id', $actor->school_id)->where('academic_year_id', $period->academic_year_id)
                ->where('is_active', true)->whereIn('id', $classIds)->count() !== count($classIds)
        ) {
            $this->invalid('class_ids', 'Kelas tidak tersedia pada tahun ajaran periode ini.');
        }
        if (
            User::query()->where('school_id', $actor->school_id)->where('role', 'teacher')->where('is_active', true)
                ->whereIn('id', $teachers)->count() !== count($teachers)
        ) {
            $this->invalid('supervisor_ids', 'Pengawas harus merupakan Guru aktif di sekolah ini.');
        }
        $exams = [];
        $packageIds = [];
        $total = 0;
        foreach ($refs as $id => $revision) {
            $version = $versions->get($id);
            if (
                !$version || (int) $version->examPackage->exam_period_id !== (int) $period->id ||
                !$version->examPackage->subject->is_active ||
                !($version->isDraft() || ($version->status === 'published' && $version->published_at !== null))
            ) {
                $this->invalid('version_refs', 'Versi paket tidak tersedia pada periode ini.');
            }
            abort_if($version->draft_revision !== $revision, 409, 'Paket ujian telah berubah. Pilih ulang versi paket.');
            $packageId = (int) $version->exam_package_id;
            if (in_array($packageId, $packageIds, true))
                $this->invalid('version_refs', 'Satu paket hanya boleh muncul sekali dalam sesi.');
            $packageIds[] = $packageId;
            $config = $version->exam_config;
            $practice = $version->practice_config;
            $main = $config['duration_minutes'] ?? null;
            $prep = $practice['duration_minutes'] ?? null;
            if (
                ($config['schema_version'] ?? null) !== 1 || !is_int($main) || $main < 1 || $main > 480 ||
                ($practice['schema_version'] ?? null) !== 1 || !is_bool($practice['required'] ?? null) ||
                !is_int($prep) || ($practice['required'] ? ($prep < 1 || $prep > 60 || !$version->practiceAssignments()->exists()) : ($prep !== 0 || $version->practiceAssignments()->exists())) || trim((string) ($practice['instructions'] ?? '')) === '' || $this->questions->compositionIssues($version) !== []
            ) {
                $this->invalid('version_refs', 'Lengkapi pengaturan, komposisi soal dan latihan pada setiap paket.');
            }
            $target = $version->targetClasses()->pluck('school_classes.id')->map(fn($id) => (int) $id)->all();
            if (array_diff($classIds, $target) !== [])
                $this->invalid('class_ids', 'Semua kelas sesi harus menjadi target setiap paket.');
            $total += $main + $prep;
            $exams[] = [
                'exam_version_id' => $id,
                'planned_revision' => $revision,
                'position' => count($exams) + 1,
                'main_minutes' => $main,
                'practice_minutes' => $prep
            ];
        }
        if ($total > $minutes)
            $this->invalid('ends_at', 'Jadwal tidak cukup untuk seluruh ujian dan latihan (' . $total . ' menit).');
        $roster = $this->activeRoster($actor, $period)->whereIn('e.school_class_id', $classIds);
        $selected = $data['enrollment_mode'] === 'selected' ? array_map('intval', $data['student_ids']) : null;
        if ($selected !== null)
            $roster->whereIn('e.student_id', $selected);
        $participants = $roster->orderBy('e.student_id')->limit(self::MAX_PARTICIPANTS + 1)
            ->get(['e.student_id', 'e.school_class_id'])
            ->map(fn($r) => ['student_id' => (int) $r->student_id, 'school_class_id' => (int) $r->school_class_id])->all();
        if (
            $selected !== null && (count($selected) !== count(array_unique($selected)) ||
                count($participants) !== count($selected))
        ) {
            $this->invalid('student_ids', 'Peserta pilihan harus aktif dan berada di kelas yang dipilih.');
        }
        if ($participants === [] || count($participants) > self::MAX_PARTICIPANTS || array_diff($classIds, array_column($participants, 'school_class_id')) !== []) {
            $this->invalid('class_ids', 'Setiap kelas harus memiliki peserta aktif, maksimal 500 peserta per sesi.');
        }
        if (count(array_unique(array_column($participants, 'student_id'))) !== count($participants)) {
            $this->invalid('class_ids', 'Data penempatan siswa tidak konsisten.');
        }
        return [$exams, $classIds, $teachers, $participants, $packageIds];
    }
    private function conflicts(User $actor, ?ExamSession $session, ExamPeriod $period, string $start, string $end, array $students, array $teachers, array $packages): void
    {
        $other = $this->sessions($actor)->where('status', '!=', 'cancelled');
        if ($session)
            $other->where('id', '!=', $session->id);
        $overlap = (clone $other)->where('starts_at', '<', $end)->where('ends_at', '>', $start);
        if ((clone $overlap)->whereHas('participants', fn($q) => $q->whereIn('student_id', $students))->exists()) {
            $this->invalid('starts_at', 'Sebagian peserta memiliki sesi lain pada waktu yang bertumpang tindih.');
        }
        if ((clone $overlap)->whereHas('supervisors', fn($q) => $q->whereIn('users.id', $teachers))->exists()) {
            $this->invalid('supervisor_ids', 'Pengawas memiliki sesi lain pada waktu yang bertumpang tindih.');
        }
        if (
            (clone $other)->where('exam_period_id', $period->id)
                ->whereHas('participants', fn($q) => $q->whereIn('student_id', $students))
                ->whereHas('exams.examVersion', fn($q) => $q->whereIn('exam_package_id', $packages))->exists()
        ) {
            $this->invalid('version_refs', 'Peserta sudah terdaftar pada paket yang sama di sesi lain dalam periode ini.');
        }
    }
    private function clearToken(ExamSession $session): void
    {
        $session->token_hash = null;
        $session->token_valid_from = null;
        $session->token_expires_at = null;
    }
    private function guard(ExamSession $session, int $revision): void
    {
        abort_if(!$session->isDraft() || $session->revision !== $revision, 409, 'Data sudah berubah atau sesi tidak dapat diedit. Muat ulang halaman.');
    }
    public function save(User $actor, ?int $id, array $input): ExamSession
    {
        return $this->mutate($actor, function (User $actor) use ($id, $input) {
            $creating = $id === null;
            $this->strictFields($input, array_merge(
                ['name', 'starts_at', 'ends_at', 'version_refs', 'class_ids', 'supervisor_ids', 'enrollment_mode', 'student_ids', 'token_ttl_minutes'],
                $creating ? ['exam_period_id', 'code'] : ['revision']
            ));
            $rules = [
                'name' => ['required', 'string', 'max:150'],
                'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
                'ends_at' => ['required', 'date_format:Y-m-d\TH:i'],
                'token_ttl_minutes' => ['required', 'integer', 'min:5', 'max:120'],
                'version_refs' => ['required', 'array', 'list', 'min:1', 'max:' . self::MAX_EXAMS],
                'version_refs.*' => ['required', 'string', 'regex:/^[1-9][0-9]{0,17}:(0|[1-9][0-9]{0,17})$/D', 'distinct'],
                'class_ids' => ['required', 'array', 'list', 'min:1', 'max:100'],
                'class_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
                'enrollment_mode' => ['required', 'in:all,selected'],
                'student_ids' => ($input['enrollment_mode'] ?? null) === 'selected' ? ['required', 'array', 'list', 'min:1', 'max:' . self::MAX_PARTICIPANTS] : ['missing'],
                'student_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
                'supervisor_ids' => ['required', 'array', 'list', 'min:1', 'max:20'],
                'supervisor_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            ];
            $rules += $creating ? ['exam_period_id' => ['required', 'integer', 'min:1'], 'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/D']] : ['revision' => ['required', 'integer', 'min:0']];
            $data = Validator::make($input, $rules)->validate();
            $session = $creating ? new ExamSession : $this->sessions($actor)->lockForUpdate()->findOrFail($id);
            if (!$creating)
                $this->guard($session, (int) $data['revision']);
            $period = $this->period($actor, $creating ? (int) $data['exam_period_id'] : (int) $session->exam_period_id);
            $zone = $creating ? $actor->school->timezone : $session->timezone;
            [$start, $end, $minutes] = $this->dates($period, $zone, $data);
            $name = trim($data['name']);
            if ($name === '')
                $this->invalid('name', 'Nama sesi wajib diisi.');
            if ($creating) {
                $code = strtoupper($data['code']);
                if ($this->sessions($actor)->where('exam_period_id', $period->id)->where('code', $code)->exists())
                    $this->invalid('code', 'Kode sesi sudah digunakan.');
                $session->school_id = $actor->school_id;
                $session->exam_period_id = $period->id;
                $session->created_by = $actor->id;
                $session->code = $code;
                $session->timezone = $zone;
            }
            [$exams, $classes, $teachers, $participants, $packages] = $this->plan($actor, $period, $data, $minutes);
            $this->conflicts($actor, $creating ? null : $session, $period, $start, $end, array_column($participants, 'student_id'), $teachers, $packages);
            $session->name = $name;
            $session->starts_at = $start;
            $session->ends_at = $end;
            $session->enrollment_mode = $data['enrollment_mode'];
            $session->token_ttl_minutes = (int) $data['token_ttl_minutes'];
            $this->clearToken($session);
            if (!$creating)
                $session->revision++;
            $session->save();
            $base = ['school_id' => $actor->school_id, 'exam_session_id' => $session->id];
            $rows = [
                'exam_session_exams' => $exams,
                'exam_session_classes' => array_map(fn($id) => ['school_class_id' => $id], $classes),
                'exam_session_supervisors' => array_map(fn($id) => ['teacher_id' => $id], $teachers),
                'exam_session_participants' => $participants
            ];
            foreach ($rows as $table => $items) {
                DB::table($table)->where($base)->delete();
                // SQLite bound parameter limits: chunk large participant lists.
                foreach (array_chunk($items, 100) as $chunk)
                    DB::table($table)->insert(array_map(fn($r) => $base + $r, $chunk));
            }
            return $this->find($actor, $session->id);
        });
    }

    public function schedule(User $actor, int $id, array $input): ExamSession
    {
        return $this->mutate($actor, function (User $actor) use ($id, $input) {
            $this->strictFields($input, ['revision', 'confirm']);
            $data = Validator::make($input, ['revision' => ['required', 'integer', 'min:0'], 'confirm' => ['accepted']])->validate();
            $session = $this->sessions($actor)->lockForUpdate()->findOrFail($id);
            $this->guard($session, (int) $data['revision']);
            if ($session->starts_at < now('UTC'))
                $this->invalid('starts_at', 'Jadwal mulai sesi sudah lewat.');
            $period = $this->period($actor, $session->exam_period_id);
            $zone = $session->timezone;
            [$start, $end, $minutes] = $this->dates($period, $zone, [
                'starts_at' => $session->starts_at->setTimezone($zone)->format('Y-m-d\TH:i'),
                'ends_at' => $session->ends_at->setTimezone($zone)->format('Y-m-d\TH:i')
            ]);
            $this->readiness->assertLicense($actor, $session->ends_at->subSecond()->setTimezone($actor->school->timezone)->format('Y-m-d'));
            $saved = $session->exams()->with('examVersion.examPackage')->get();
            $roster = $session->participants()->orderBy('student_id')->get();
            $classes = $session->targetClasses()->pluck('school_classes.id')->map(fn($id) => (int) $id)->all();
            $teachers = $session->supervisors()->pluck('users.id')->map(fn($id) => (int) $id)->all();
            if (
                $saved->isEmpty() || $saved->count() > self::MAX_EXAMS || $classes === [] || count($classes) > 100 ||
                $teachers === [] || count($teachers) > 20 || $roster->isEmpty() || $roster->count() > self::MAX_PARTICIPANTS
            ) {
                $this->invalid('session', 'Rencana sesi belum lengkap.');
            }
            foreach ($saved as $row) {
                $v = $row->examVersion;
                abort_if($row->planned_revision !== $v->draft_revision, 409, 'Paket berubah. Pilih ulang versi dan simpan rencana.');
                if ($v->status !== 'published' || $v->published_at === null)
                    $this->invalid('version_refs', 'Seluruh paket harus dipublikasikan.');
                $this->readiness->validate($actor, $v->examPackage, $v);
            }
            $refs = $saved->map(fn($r) => $r->exam_version_id . ':' . $r->planned_revision)->all();
            $studentIds = $roster->pluck('student_id')->map(fn($id) => (int) $id)->all();
            $plan = ['version_refs' => $refs, 'class_ids' => $classes, 'supervisor_ids' => $teachers, 'enrollment_mode' => $session->enrollment_mode];
            if ($session->enrollment_mode === 'selected')
                $plan['student_ids'] = $studentIds;
            [$exams, , $teachers, $participants, $packages] = $this->plan($actor, $period, $plan, $minutes);
            $snapshot = $saved->map(fn($r) => [
                'exam_version_id' => (int) $r->exam_version_id,
                'planned_revision' => $r->planned_revision,
                'position' => $r->position,
                'main_minutes' => $r->main_minutes,
                'practice_minutes' => $r->practice_minutes
            ])->all();
            $savedRoster = $roster->map(fn($r) => ['student_id' => (int) $r->student_id, 'school_class_id' => (int) $r->school_class_id])->all();
            if ($snapshot !== $exams || $savedRoster !== $participants) {
                $this->invalid('session', 'Daftar peserta atau durasi berubah. Simpan ulang rencana sesi sebelum menetapkan jadwal.');
            }
            $this->conflicts($actor, $session, $period, $start, $end, $studentIds, $teachers, $packages);
            $session->status = 'scheduled';
            $session->revision++;
            $this->clearToken($session);
            $session->save();
            return $this->find($actor, $session->id);
        });
    }

    public function cancel(User $actor, int $id, array $input): ExamSession
    {
        return $this->mutate($actor, function (User $actor) use ($id, $input) {
            $this->strictFields($input, ['revision', 'confirm']);
            $data = Validator::make($input, ['revision' => ['required', 'integer', 'min:0'], 'confirm' => ['accepted']])->validate();
            $session = $this->sessions($actor)->lockForUpdate()->findOrFail($id);
            abort_if(
                $session->revision !== (int) $data['revision'] ||
                !($session->isDraft() || ($session->status === 'scheduled' && $session->starts_at > now('UTC'))),
                409,
                'Sesi sudah berubah atau tidak dapat dibatalkan.'
            );
            $session->status = 'cancelled';
            $session->revision++;
            $this->clearToken($session);
            $session->save();
            return $session;
        });
    }
    // Token issuance only; student admission is a separate future service.
    public function issueToken(User $actor, int $id, array $input): array
    {
        return $this->mutate($actor, function (User $actor) use ($id, $input) {
            $this->strictFields($input, ['revision']);
            $data = Validator::make($input, ['revision' => ['required', 'integer', 'min:0']])->validate();
            $session = $this->sessions($actor)->lockForUpdate()->findOrFail($id);
            abort_if(
                $session->revision !== (int) $data['revision'] || !in_array($session->status, ['draft', 'scheduled'], true),
                409,
                'Sesi sudah berubah atau tidak dapat membuat token.'
            );
            if ($session->status === 'scheduled') {
                $this->readiness->assertLicense($actor, $session->ends_at->subSecond()->setTimezone($actor->school->timezone)->format('Y-m-d'));
            }
            $now = now('UTC');
            if ($session->ends_at <= $now)
                $this->invalid('token', 'Jadwal sesi sudah berakhir.');
            foreach ($session->exams()->with('examVersion')->get() as $row) {
                abort_if($row->planned_revision !== $row->examVersion->draft_revision, 409, 'Paket berubah. Simpan ulang rencana sesi.');
                abort_if($session->status === 'scheduled' && ($row->examVersion->status !== 'published' || $row->examVersion->published_at === null), 409, 'Paket belum dipublikasikan.');
            }
            $from = $session->starts_at > $now ? $session->starts_at : $now->toImmutable();
            $expiry = $from->addMinutes($session->token_ttl_minutes);
            if ($expiry > $session->ends_at)
                $expiry = $session->ends_at;
            $token = strtoupper(bin2hex(random_bytes(6)));
            $session->token_hash = Hash::make($token);
            $session->token_valid_from = $from;
            $session->token_expires_at = $expiry;
            $session->revision++;
            $session->save();
            return ['session' => $session, 'token' => $token];
        });
    }
}