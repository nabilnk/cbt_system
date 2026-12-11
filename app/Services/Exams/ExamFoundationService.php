<?php

namespace App\Services\Exams;

use App\Models\{ExamPeriod, ExamPackage, ExamVersion, School, Semester, Subject, User};
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, Gate, Validator};
use Illuminate\Validation\ValidationException;

class ExamFoundationService
{
    private function authorize(User $actor): void
    {
        abort_unless($actor->isAdmin() && $actor->canAccessSchool(), 403);
        Gate::forUser($actor)->authorize('manageMasterData', $actor->school);
    }

    private function mutate(User $actor, Closure $operation): mixed
    {
        $this->authorize($actor);
        return DB::transaction(function () use ($actor, $operation) {
            $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
            $fresh = $school->users()->findOrFail($actor->id);
            $fresh->setRelation('school', $school);
            $this->authorize($fresh);
            return $operation($fresh);
        }, 3);
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    // All writes use the existing school-wide lock convention.
    public function periods(User $actor): Builder
    {
        $this->authorize($actor);
        return ExamPeriod::query()->where('school_id', $actor->school_id);
    }

    public function packages(User $actor): Builder
    {
        $this->authorize($actor);
        return ExamPackage::query()->where('school_id', $actor->school_id);
    }

    public function semesters(User $actor): Builder
    {
        $this->authorize($actor);
        return Semester::query()->where('school_id', $actor->school_id);
    }

    public function subjects(User $actor): Builder
    {
        $this->authorize($actor);
        return Subject::query()->where('school_id', $actor->school_id)->where('is_active', true);
    }

    private function periodRules(bool $creating, bool $independent = false): array
    {
        return [
            'calendar_mode' => $creating ? ['sometimes', 'in:academic,independent'] : ['missing'],
            'semester_id' => $creating && !$independent ? ['required', 'integer', 'min:1'] : ['missing'],
            'independent_code' => ['missing'],
            'code' => $creating ? ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9_-]+$/D'] : ['missing'],
            'name' => ['required', 'string', 'max:150'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'revision' => $creating ? ['missing'] : ['required', 'integer', 'min:0'],
            'school_id' => ['missing'],
            'academic_year_id' => ['missing'],
            'created_by' => ['missing'],
            'archived_at' => ['missing'],
            'status' => ['missing'],
        ];
    }

    private function checkDates(Semester $semester, string $start, string $end): void
    {
        if ($start < $semester->starts_on->format('Y-m-d') || $end > $semester->ends_on->format('Y-m-d')) {
            $this->invalid('starts_on', 'Tanggal periode harus berada dalam rentang semester.');
        }
    }

    public function createPeriod(User $actor, array $input): ExamPeriod
    {
        return $this->mutate($actor, function (User $actor) use ($input) {
            $data = Validator::make($input, $this->periodRules(true, ($input['calendar_mode'] ?? null) === 'independent'))->validate();
            $semester = isset($data['semester_id']) ? $this->semesters($actor)->findOrFail((int) $data['semester_id']) : null;
            if ($semester !== null) {
                $this->checkDates($semester, $data['starts_on'], $data['ends_on']);
            }
            $code = strtoupper($data['code']);
            if ($this->periods($actor)->where('semester_id', $semester?->id)->where('code', $code)->exists()) {
                $this->invalid('code', $semester ? 'Kode periode sudah digunakan pada semester ini.' : 'Kode periode independen sudah digunakan.');
            }
            $period = new ExamPeriod;
            $period->school_id = $actor->school_id;
            $period->calendar_mode = $data['calendar_mode'] ?? 'academic';
            $period->academic_year_id = $semester?->academic_year_id;
            $period->semester_id = $semester?->id;
            $period->code = $code;
            $period->name = trim($data['name']);
            if ($period->name === '') {
                $this->invalid('name', 'Nama periode wajib diisi.');
            }
            $period->starts_on = $data['starts_on'];
            $period->ends_on = $data['ends_on'];
            $period->created_by = $actor->id;
            $period->save();
            return $period;
        });
    }

    public function updatePeriod(User $actor, int $id, array $input): ExamPeriod
    {
        return $this->mutate($actor, function (User $actor) use ($id, $input) {
            $period = $this->periods($actor)->lockForUpdate()->findOrFail($id);
            $data = Validator::make($input, $this->periodRules(false))->validate();
            abort_if($period->revision !== (int) $data['revision'], 409, 'Data sudah berubah. Muat ulang halaman.');
            abort_if($period->isArchived(), 409, 'Periode sudah diarsipkan.');
            if (!$period->datesFitCalendar($data['starts_on'], $data['ends_on'])) {
                $this->invalid('starts_on', 'Tanggal periode harus berada dalam rentang semester.');
            }
            // Keep the period window stable after the first package is created.
            if (
                $period->packages()->exists() && (
                    $data['starts_on'] !== $period->starts_on->format('Y-m-d') ||
                    $data['ends_on'] !== $period->ends_on->format('Y-m-d')
                )
            ) {
                $this->invalid('starts_on', 'Tanggal periode terkunci karena sudah memiliki paket ujian.');
            }
            $period->name = trim($data['name']);
            if ($period->name === '') {
                $this->invalid('name', 'Nama periode wajib diisi.');
            }
            $period->starts_on = $data['starts_on'];
            $period->ends_on = $data['ends_on'];
            $period->revision++;
            $period->save();
            return $period;
        });
    }

    private function assertUsablePeriod(User $actor, ExamPeriod $period): void
    {
        abort_if($period->isArchived(), 409, 'Periode sudah diarsipkan.');
        if (!$period->datesFitCalendar($period->starts_on->format('Y-m-d'), $period->ends_on->format('Y-m-d'))) {
            $this->invalid('starts_on', 'Tanggal periode harus berada dalam rentang semester.');
        }
    }

    public function archivePeriod(User $actor, int $id, array $input): ExamPeriod
    {
        return $this->mutate($actor, function (User $actor) use ($id, $input) {
            $period = $this->periods($actor)->lockForUpdate()->findOrFail($id);
            $data = Validator::make($input, ['revision' => ['required', 'integer', 'min:0'], 'confirm' => ['accepted']])->validate();
            abort_if($period->revision !== (int) $data['revision'] || $period->isArchived(), 409, 'Data sudah berubah. Muat ulang halaman.');
            // Batch 4.1 archive is limited to empty periods; later session lifecycle will extend this rule.
            if ($period->packages()->exists()) {
                $this->invalid('period', 'Periode yang sudah memiliki paket ujian tidak dapat diarsipkan.');
            }
            $period->archived_at = now();
            $period->revision++;
            $period->save();
            return $period;
        });
    }

    private function packageRules(bool $creating): array
    {
        return [
            'exam_period_id' => $creating ? ['required', 'integer', 'min:1'] : ['missing'],
            'subject_id' => $creating ? ['required', 'integer', 'min:1'] : ['missing'],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'version_id' => $creating ? ['missing'] : ['required', 'integer', 'min:1'],
            'draft_revision' => $creating ? ['missing'] : ['required', 'integer', 'min:0'],
            'school_id' => ['missing'],
            'created_by' => ['missing'],
            'status' => ['missing'],
            'version_number' => ['missing'],
            'published_at' => ['missing'],
            'question_ids' => ['missing'],
            'scoring_config' => ['missing'],
            'exam_config' => ['missing'],
            'class_ids' => ['missing'],
            'duration_minutes' => ['missing'],
            'submit_mode' => ['missing'],
            'minimum_submit_minutes' => ['missing'],
            'navigation_mode' => ['missing'],
            'scoring_mode' => ['missing'],
            'weight_mode' => ['missing'],
            'type_weights' => ['missing'],
            'shuffle_questions' => ['missing'],
            'shuffle_answers' => ['missing'],
            'show_result' => ['missing'],
            'violation_tolerance' => ['missing'],
        ];
    }

    private function setMetadata(ExamVersion $version, array $data): void
    {
        $version->title = trim($data['title']);
        if ($version->title === '') {
            $this->invalid('title', 'Nama ujian wajib diisi.');
        }
        $description = trim($data['description'] ?? '');
        $version->description = $description === '' ? null : $description;
    }

    public function createPackage(User $actor, array $input): ExamPackage
    {
        return $this->mutate($actor, function (User $actor) use ($input) {
            $data = Validator::make($input, $this->packageRules(true))->validate();
            $period = $this->periods($actor)->lockForUpdate()->findOrFail((int) $data['exam_period_id']);
            $this->assertUsablePeriod($actor, $period);
            $subject = $this->subjects($actor)->findOrFail((int) $data['subject_id']);
            $package = new ExamPackage;
            $package->school_id = $actor->school_id;
            $package->exam_period_id = $period->id;
            $package->subject_id = $subject->id;
            $package->created_by = $actor->id;
            $package->save();
            $version = new ExamVersion;
            $version->school_id = $actor->school_id;
            $version->exam_package_id = $package->id;
            $version->created_by = $actor->id;
            $version->version_number = 1;
            $this->setMetadata($version, $data);
            $version->save();
            // Invalidate forms opened before the first package was added.
            $period->revision++;
            $period->save();
            return $package->load('latestVersion');
        });
    }

    public function mutateDraft(User $actor, int $id, array $reference, Closure $operation): ExamPackage
    {
        return $this->mutate($actor, function (User $actor) use ($id, $reference, $operation) {
            $package = $this->packages($actor)->lockForUpdate()->findOrFail($id);
            $data = Validator::make($reference, [
                'version_id' => ['required', 'integer', 'min:1'],
                'draft_revision' => ['required', 'integer', 'min:0'],
            ])->validate();
            $period = $this->periods($actor)->lockForUpdate()->findOrFail($package->exam_period_id);
            $this->assertUsablePeriod($actor, $period);
            $this->subjects($actor)->findOrFail($package->subject_id);
            $version = $package->versions()->orderByDesc('version_number')->lockForUpdate()->firstOrFail();
            abort_if(!$version->isDraft() || (int) $version->id !== (int) $data['version_id'] ||
                $version->draft_revision !== (int) $data['draft_revision'], 409, 'Data sudah berubah. Muat ulang halaman.');
            $operation($actor, $package, $version, $period);
            $version->draft_revision++;
            $version->save();
            $package->touch();
            return $package->load('latestVersion');
        });
    }

    public function revisePublished(User $actor, int $id, array $input): ExamPackage
    {
        return $this->mutate($actor, function (User $actor) use ($id, $input) {
            $data = Validator::make($input, [
                'version_id' => ['required', 'integer', 'min:1'],
                'draft_revision' => ['required', 'integer', 'min:0'],
                'confirm' => ['accepted']
            ])->validate();
            $package = $this->packages($actor)->lockForUpdate()->findOrFail($id);
            $period = $this->periods($actor)->lockForUpdate()->findOrFail($package->exam_period_id);
            $this->assertUsablePeriod($actor, $period);
            $this->subjects($actor)->findOrFail($package->subject_id);
            $old = $package->versions()->orderByDesc('version_number')->lockForUpdate()->firstOrFail();
            abort_if(
                $old->status !== 'published' || $old->published_at === null ||
                (int) $old->id !== (int) $data['version_id'] || $old->draft_revision !== (int) $data['draft_revision'],
                409,
                'Versi telah berubah atau masih ada draft. Muat ulang halaman.'
            );
            $next = new ExamVersion;
            $next->school_id = $actor->school_id;
            $next->exam_package_id = $package->id;
            $next->created_by = $actor->id;
            $next->version_number = $old->version_number + 1;
            $next->title = $old->title;
            $next->description = $old->description;
            $next->exam_config = $old->exam_config;
            $next->practice_config = $old->practice_config;
            $next->status = 'draft';
            $next->draft_revision = 0;
            $next->published_at = null;
            $next->save();
            $base = ['school_id' => $actor->school_id, 'exam_version_id' => $next->id];
            $now = now();
            foreach ([
                'exam_version_classes' => ['school_class_id'],
                'exam_version_questions' => ['question_version_id', 'position', 'weight_points'],
                'exam_version_practice_questions' => ['question_version_id', 'position']
            ] as $table => $fields) {
                $rows = DB::table($table)->where('school_id', $actor->school_id)->where('exam_version_id', $old->id)->get($fields);
                foreach ($rows->chunk(100) as $chunk) {
                    $copy = $chunk->map(fn($r) => $base + (array) $r + ($table === 'exam_version_classes' ? [] : ['created_at' => $now, 'updated_at' => $now]))->all();
                    DB::table($table)->insert($copy);
                }
            }
            $package->touch();
            return $package->load('latestVersion');
        });
    }

    public function updatePackage(User $actor, int $id, array $input): ExamPackage
    {
        return $this->mutateDraft(
            $actor,
            $id,
            $input,
            function (User $actor, ExamPackage $package, ExamVersion $version, ExamPeriod $period) use ($input) {
                $data = Validator::make($input, $this->packageRules(false))->validate();
                $this->setMetadata($version, $data);
            }
        );
    }
}
