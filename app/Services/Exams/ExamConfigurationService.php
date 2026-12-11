<?php

namespace App\Services\Exams;

use App\Enums\QuestionType;
use App\Models\{ExamPackage, ExamPeriod, ExamVersion, SchoolClass, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class ExamConfigurationService
{
    public function __construct(private readonly ExamFoundationService $exams)
    {
    }

    public function classes(User $actor, ExamPackage $package): Builder
    {
        // Do not trust a package passed by an external caller.
        $record = $this->exams->packages($actor)->with('period')->findOrFail($package->id);
        return SchoolClass::query()->where('school_id', $actor->school_id)
            ->where('academic_year_id', $record->period->academic_year_id);
    }

    public function defaults(): array
    {
        return [
            'schema_version' => 1,
            'duration_minutes' => 90,
            'submit_mode' => 'flexible',
            'minimum_submit_minutes' => null,
            'navigation_mode' => 'free',
            'scoring_mode' => 'regular',
            'weight_mode' => 'equal',
            'type_weights' => null,
            'shuffle_questions' => false,
            'shuffle_answers' => false,
            'show_result' => false,
            'violation_tolerance' => 2,
            'fullscreen_required' => true,
            'single_active_device' => true,
            'desktop_only' => true,
        ];
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    private function validated(array $input, ExamPeriod $period): array
    {
        $regular = ($input['scoring_mode'] ?? null) === 'regular';
        $byType = $regular && ($input['weight_mode'] ?? null) === 'by_type';
        $minimum = ($input['submit_mode'] ?? null) === 'minimum';
        $keys = array_column(QuestionType::cases(), 'value');
        $rules = [
            'version_id' => ['required', 'integer', 'min:1'],
            'draft_revision' => ['required', 'integer', 'min:0'],
            'class_ids' => $period->isIndependent() ? ['sometimes', 'array', 'size:0'] : ['required', 'array', 'list', 'min:1', 'max:100'],
            'class_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:480'],
            'submit_mode' => ['required', Rule::in(['flexible', 'minimum', 'blocking'])],
            'minimum_submit_minutes' => $minimum ? ['required', 'integer', 'min:1', 'lt:duration_minutes'] : ['missing'],
            'navigation_mode' => ['required', Rule::in(['free', 'sequential'])],
            'scoring_mode' => ['required', Rule::in(['regular', 'response_based'])],
            'weight_mode' => $regular ? ['required', Rule::in(['equal', 'by_type', 'per_question'])] : ['missing'],
            'type_weights' => $byType ? ['required', 'array:' . implode(',', $keys), 'required_array_keys:' . implode(',', $keys)] : ['missing'],
            'shuffle_questions' => ['required', 'boolean'],
            'shuffle_answers' => ['required', 'boolean'],
            'show_result' => ['required', 'boolean'],
            'publication_mode' => $regular ? ['sometimes','in:manual,automatic'] : ['sometimes','in:cohort'],
            'violation_tolerance' => ['required', 'integer', 'min:0', 'max:20'],
        ];
        foreach ($keys as $key) {
            $rules['type_weights.' . $key] = $byType ? ['required', 'integer', 'min:0', 'max:100'] : ['missing'];
        }
        $allowed = [
            'version_id',
            'draft_revision',
            'class_ids',
            'duration_minutes',
            'submit_mode',
            'minimum_submit_minutes',
            'navigation_mode',
            'scoring_mode',
            'weight_mode',
            'type_weights',
            'shuffle_questions',
            'shuffle_answers',
            'show_result',
            'publication_mode',
            'violation_tolerance',
            '_token',
            '_method'
        ];
        $unknown = array_diff(array_keys($input), $allowed);
        if ($unknown !== []) {
            $errors = [];
            foreach ($unknown as $field) {
                $errors[$field] = 'Field tidak dapat diubah melalui pengaturan ini.';
            }
            throw ValidationException::withMessages($errors);
        }
        $data = Validator::make($input, $rules, [
            'class_ids.required' => 'Pilih minimal satu kelas.',
            'minimum_submit_minutes.lt' => 'Waktu minimum harus lebih kecil daripada durasi ujian.',
        ])->validate();

        $ids = array_map('intval', $data['class_ids'] ?? []);
        if (count($ids) !== count(array_unique($ids))) {
            $this->invalid('class_ids', 'Kelas tidak boleh duplikat.');
        }
        sort($ids, SORT_NUMERIC);
        $weights = null;
        if ($byType) {
            $weights = [];
            foreach ($keys as $key) {
                $weights[$key] = (int) $data['type_weights'][$key];
            }
            if (array_sum($weights) !== 100) {
                $this->invalid('type_weights', 'Total bobot jenis soal harus 100%.');
            }
        }

        return [
            $ids,
            [
                'schema_version' => 1,
                'duration_minutes' => (int) $data['duration_minutes'],
                'submit_mode' => $data['submit_mode'],
                'minimum_submit_minutes' => $minimum ? (int) $data['minimum_submit_minutes'] : null,
                'navigation_mode' => $data['navigation_mode'],
                'scoring_mode' => $data['scoring_mode'],
                'weight_mode' => $regular ? $data['weight_mode'] : null,
                'type_weights' => $weights,
                'shuffle_questions' => (bool) $data['shuffle_questions'],
                'shuffle_answers' => (bool) $data['shuffle_answers'],
                'show_result' => (bool) $data['show_result'],
                'violation_tolerance' => (int) $data['violation_tolerance'],
                'fullscreen_required' => true,
                'single_active_device' => true,
                'desktop_only' => true,
            ] + (isset($data['publication_mode']) ? ['publication_mode'=>$data['publication_mode']] : [])
        ];
    }

    // Revalidate persisted settings using the same input validator, without writing anything.
    public function validateStored(ExamVersion $version, ExamPeriod $period): void
    {
        $stored = $version->exam_config;
        if (!is_array($stored))
            $this->invalid('exam_config', 'Simpan pengaturan ujian terlebih dahulu.');
        $ids = $version->targetClasses()->pluck('school_classes.id')->map(fn($id) => (int) $id)->all();
        $input = ['version_id' => $version->id, 'draft_revision' => $version->draft_revision, 'class_ids' => $ids];
        foreach ([
            'duration_minutes',
            'submit_mode',
            'navigation_mode',
            'scoring_mode',
            'shuffle_questions',
            'shuffle_answers',
            'show_result',
            'violation_tolerance'
        ] as $key) {
            $input[$key] = $stored[$key] ?? null;
        }
        if (array_key_exists('publication_mode', $stored)) {
            $input['publication_mode'] = $stored['publication_mode'];
        }
        if (($stored['submit_mode'] ?? null) === 'minimum')
            $input['minimum_submit_minutes'] = $stored['minimum_submit_minutes'] ?? null;
        if (($stored['scoring_mode'] ?? null) === 'regular') {
            $input['weight_mode'] = $stored['weight_mode'] ?? null;
            if ($input['weight_mode'] === 'by_type')
                $input['type_weights'] = $stored['type_weights'] ?? null;
        }
        [$ids, $canonical] = $this->validated($input, $period);
        // JSON object key order is not meaningful; types and keys are.
        $sort = function (array $data) use (&$sort): array {
            foreach ($data as &$value)
                if (is_array($value))
                    $value = $sort($value);
            unset($value);
            ksort($data);
            return $data;
        };
        if ($sort($stored) !== $sort($canonical))
            $this->invalid('exam_config', 'Konfigurasi tersimpan tidak konsisten. Simpan ulang pengaturan.');
        if (
            SchoolClass::query()->where('school_id', $version->school_id)->where('academic_year_id', $period->academic_year_id)
                ->where('is_active', true)->whereIn('id', $ids)->count() !== count($ids)
        ) {
            $this->invalid('class_ids', 'Kelas target tidak lagi tersedia pada tahun ajaran periode ini.');
        }
    }

    public function save(User $actor, int $packageId, array $input): ExamPackage
    {
        return $this->exams->mutateDraft(
            $actor,
            $packageId,
            $input,
            function (User $actor, ExamPackage $package, ExamVersion $version, ExamPeriod $period) use ($input) {
                [$ids, $config] = $this->validated($input, $period);
                $found = SchoolClass::query()->where('school_id', $actor->school_id)
                    ->where('academic_year_id', $period->academic_year_id)
                    ->where('is_active', true)->whereIn('id', $ids)->count();
                if ($found !== count($ids)) {
                    $this->invalid('class_ids', 'Salah satu kelas tidak tersedia pada tahun ajaran periode ini.');
                }
                // All validation precedes replacement. Shared transaction also saves version and bumps revision.
                DB::table('exam_version_classes')->where('school_id', $actor->school_id)
                    ->where('exam_version_id', $version->id)->delete();
                DB::table('exam_version_classes')->insert(array_map(fn($id) => [
                    'school_id' => $actor->school_id,
                    'exam_version_id' => $version->id,
                    'school_class_id' => $id,
                ], $ids));
                $version->exam_config = $config;
            }
        );
    }
}
