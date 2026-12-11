<?php

namespace App\Services\Exams;

use App\Enums\{QuestionType, QuestionVersionStatus};
use App\Models\{ExamPackage, ExamPeriod, ExamVersion, QuestionVersion, User};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\{Rule, ValidationException};

class ExamQuestionService
{
    public const MAX_QUESTIONS = 200;
    public const PAGE_SIZE = 25;

    public function __construct(private readonly ExamFoundationService $exams)
    {
    }

    private function invalid(string $message, string $field = 'selection'): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    public function package(User $actor, int $id): ExamPackage
    {
        return $this->exams->packages($actor)->with(['period', 'subject', 'latestVersion'])->findOrFail($id);
    }

    private function published(ExamPackage $package): Builder
    {
        return QuestionVersion::query()->where('school_id', $package->school_id)
            ->where('subject_id', $package->subject_id)
            ->where('status', QuestionVersionStatus::Published->value)
            ->whereNotNull('published_at');
    }

    private function summary(QuestionVersion $v, int $points = 1): array
    {
        return [
            'version_id' => (string) $v->id,
            'question_id' => (string) $v->question_id,
            'version_number' => $v->version_number,
            'title' => $v->title,
            'competency' => $v->competency ?? '',
            'type' => $v->question->type->value,
            'type_label' => $v->question->type->label(),
            'weight_points' => $points,
            'detail_url' => route('admin.questions.versions.show', ['question' => $v->question_id, 'version' => $v->id]),
        ];
    }

    // Only latest PUBLISHED version per question is offered; a newer draft does not hide it.
    public function catalog(User $actor, int $id, array $input, bool $practice = false): array
    {
        $package = $this->package($actor, $id);
        $filters = Validator::make($input, [
            'q' => ['nullable', 'string', 'max:150'],
            'type' => ['nullable', Rule::enum(QuestionType::class)],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'random_count' => ['sometimes', 'integer', 'min:1', 'max:200'],
            'exclude' => ['sometimes', 'array', 'list', 'max:200'],
            'exclude.*' => ['required', 'integer', 'min:1', 'distinct'],
        ])->validate();
        $q = trim($filters['q'] ?? '');
        $query = $this->published($package)
            ->whereNotIn('question_id', $this->assignedQuestionIds($package->latestVersion, !$practice))
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('question_versions as newer')
                    ->whereColumn('newer.school_id', 'question_versions.school_id')
                    ->whereColumn('newer.question_id', 'question_versions.question_id')
                    ->whereColumn('newer.version_number', '>', 'question_versions.version_number')
                    ->where('newer.status', 'published')->whereNotNull('newer.published_at');
            })
            ->with('question:id,type')
            ->select(['id', 'school_id', 'subject_id', 'question_id', 'version_number', 'title', 'competency'])
            ->when(($filters['type'] ?? null) !== null, fn($b) => $b->whereHas('question', fn($q) => $q->where('type', $filters['type'])))
            ->when($q !== '', fn($b) => $b->where(fn($s) => $s->where('title', 'like', '%' . $q . '%')->orWhere('competency', 'like', '%' . $q . '%')));
        if (isset($filters['random_count'])) {
            $rows = $query->whereNotIn('question_id', $filters['exclude'] ?? [])
                ->inRandomOrder()->limit((int) $filters['random_count'])->get();
            return ['items' => $rows->map(fn($v) => $this->summary($v))->values()->all()];
        }
        $page = $query->orderBy('id')->paginate(self::PAGE_SIZE, ['*'], 'page', (int) ($filters['page'] ?? 1));
        return [
            'items' => $page->getCollection()->map(fn($v) => $this->summary($v))->values()->all(),
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total()
        ];
    }

    public function assignedQuestionIds(ExamVersion $version, bool $practice = false): array
    {
        $table = $practice ? 'exam_version_practice_questions' : 'exam_version_questions';
        return DB::table($table . ' as assignment')
            ->join('question_versions as qv', function ($join) {
                $join->on('qv.id', '=', 'assignment.question_version_id')
                    ->on('qv.school_id', '=', 'assignment.school_id');
            })
            ->where('assignment.school_id', $version->school_id)
            ->where('assignment.exam_version_id', $version->id)
            ->pluck('qv.question_id')->all();
    }

    public function selected(ExamVersion $version, bool $practice = false): array
    {
        $relation = $practice ? $version->practiceAssignments() : $version->questionAssignments();
        return $relation->with('questionVersion.question')->get()
            ->map(fn($row) => $this->summary($row->questionVersion, $practice ? 1 : $row->weight_points))->values()->all();
    }

    // Preliminary composition warnings, not a publication gate by themselves.
    public function compositionIssues(ExamVersion $version): array
    {
        $config = $version->exam_config;
        if (!is_array($config)) {
            return ['Simpan pengaturan ujian terlebih dahulu.'];
        }
        $rows = $this->selected($version);
        if ($rows === []) {
            return ['Pilih minimal satu soal.'];
        }
        if (($config['scoring_mode'] ?? null) !== 'regular' || ($config['weight_mode'] ?? null) !== 'by_type') {
            return [];
        }
        $used = array_column($rows, 'type');
        $issues = [];
        foreach (QuestionType::cases() as $type) {
            $has = in_array($type->value, $used, true);
            $weight = $config['type_weights'][$type->value] ?? 0;
            if ($has && $weight <= 0) {
                $issues[] = $type->label() . ': soal tersedia tetapi bobot 0%.';
            }
            if (!$has && $weight > 0) {
                $issues[] = $type->label() . ': bobot positif tetapi belum ada soal.';
            }
        }
        return $issues;
    }

    public function save(User $actor, int $id, array $input): ExamPackage
    {
        return $this->exams->mutateDraft(
            $actor,
            $id,
            $input,
            function (User $actor, ExamPackage $package, ExamVersion $version, ExamPeriod $period) use ($input) {
                $unknown = array_diff(array_keys($input), ['version_id', 'draft_revision', 'selection', '_token', '_method']);
                if ($unknown !== []) {
                    throw ValidationException::withMessages(array_fill_keys($unknown, 'Field tidak dapat diubah melalui daftar soal.'));
                }
                if (!is_array($version->exam_config) || (!$period->isIndependent() && !$version->targetClasses()->exists())) {
                    $this->invalid('Simpan pengaturan dan kelas peserta terlebih dahulu.');
                }
                $data = Validator::make($input, ['selection' => ['required', 'string', 'max:50000', 'json']])->validate();
                // Decode without associative conversion first so {} cannot masquerade as [].
                $decoded = json_decode($data['selection'], false, 32);
                if (!is_array($decoded) || !array_is_list($decoded) || count($decoded) > self::MAX_QUESTIONS) {
                    $this->invalid('Daftar soal harus berupa list, maksimal 200 soal.');
                }
                $items = [];
                foreach ($decoded as $row) {
                    if (!$row instanceof \stdClass) {
                        $this->invalid('Format daftar soal tidak valid.');
                    }
                    $items[] = (array) $row;
                }
                $items = Validator::make(['items' => $items], [
                    'items' => ['present', 'array', 'list', 'max:200'],
                    'items.*' => ['required', 'array:version_id,weight_points'],
                    'items.*.version_id' => ['required', 'integer', 'min:1', 'distinct'],
                    'items.*.weight_points' => ['required', 'integer', 'min:1', 'max:1000'],
                ])->validate()['items'];
                $ids = array_map(fn($r) => (int) $r['version_id'], $items);
                if (count($ids) !== count(array_unique($ids))) {
                    $this->invalid('Versi soal tidak boleh duplikat.');
                }
                // Existing pinned historical versions remain valid. New explicit IDs may also select a published historical version.
                $versions = $this->published($package)->whereIn('id', $ids)->get()->keyBy('id');
                if ($versions->count() !== count($ids)) {
                    $this->invalid('Salah satu versi soal tidak tersedia atau belum dipublikasikan.');
                }
                $questionIds = $versions->pluck('question_id')->all();
                if (count($questionIds) !== count(array_unique($questionIds))) {
                    $this->invalid('Pilih hanya satu versi untuk setiap soal.');
                }
                if (array_intersect($questionIds, $this->assignedQuestionIds($version, true)) !== []) {
                    $this->invalid('Soal ujian utama tidak boleh sama dengan soal latihan, termasuk versi yang berbeda.');
                }
                // No writes before complete validation. School lock shared with Bank Soal and other exam mutations.
                DB::table('exam_version_questions')->where('school_id', $actor->school_id)->where('exam_version_id', $version->id)->delete();
                if ($items !== []) {
                    $now = now();
                    $rows = [];
                    foreach ($items as $index => $item) {
                        $rows[] = [
                            'school_id' => $actor->school_id,
                            'exam_version_id' => $version->id,
                            'question_version_id' => (int) $item['version_id'],
                            'position' => $index + 1,
                            'weight_points' => (int) $item['weight_points'],
                            'created_at' => $now,
                            'updated_at' => $now
                        ];
                    }
                    DB::table('exam_version_questions')->insert($rows);
                }
            }
        );
    }
}
