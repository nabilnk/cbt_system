<?php
namespace App\Services\Exams;

use App\Enums\QuestionVersionStatus;
use App\Models\{ExamPackage, ExamPeriod, ExamVersion, QuestionVersion, User};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

class ExamPracticeService
{
    public const MAX_QUESTIONS = 20;
    public const MAX_MINUTES = 60;

    public function __construct(
        private readonly ExamFoundationService $exams,
        private readonly ExamQuestionService $questions
    ) {}

    public function defaults(): array
    {
        return ['schema_version'=>1,'required'=>true,'duration_minutes'=>5,
            'instructions'=>'Bacalah petunjuk ujian dengan saksama. Selesaikan latihan sebelum memulai ujian utama.'];
    }

    private function invalid(string $message, string $field = 'selection'): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }

    public function save(User $actor, int $id, array $input): ExamPackage
    {
        return $this->exams->mutateDraft($actor, $id, $input,
            function (User $actor, ExamPackage $package, ExamVersion $version, ExamPeriod $period) use ($input) {
                $allowed = ['version_id','draft_revision','duration_minutes','instructions','selection','practice_enabled','_token','_method'];
                $unknown = array_diff(array_keys($input), $allowed);
                if ($unknown !== []) {
                    throw ValidationException::withMessages(array_fill_keys($unknown,'Field tidak dapat diubah melalui pengaturan latihan.'));
                }
                if (! is_array($version->exam_config) || (!$period->isIndependent() && !$version->targetClasses()->exists())) {
                    $this->invalid('Simpan pengaturan ujian dan kelas peserta terlebih dahulu.');
                }
                $data = Validator::make($input, [
                    'practice_enabled'=>['sometimes','boolean'],
                    'duration_minutes'=>['required','integer','min:0','max:'.self::MAX_MINUTES],
                    'instructions'=>['required','string','max:5000'],
                    'selection'=>['required','string','max:10000','json'],
                ])->validate();
                $instructions = trim($data['instructions']);
                if (preg_match('/[^\s\p{Z}]/u', $instructions) !== 1) {
                    $this->invalid('Petunjuk ujian wajib diisi.','instructions');
                }
                $enabled = (bool) ($data['practice_enabled'] ?? true);
                if (!$enabled) {
                    $version->practice_config = ['schema_version'=>1,'required'=>false,'duration_minutes'=>0,'instructions'=>$instructions];
                    DB::table('exam_version_practice_questions')->where('school_id',$actor->school_id)->where('exam_version_id',$version->id)->delete();
                    return;
                }
                if ((int)$data['duration_minutes'] < 1) $this->invalid('Durasi latihan minimal satu menit.','duration_minutes');
                $decoded = json_decode($data['selection'], false, 32);
                if (! is_array($decoded) || ! array_is_list($decoded) || count($decoded) < 1 || count($decoded) > self::MAX_QUESTIONS) {
                    $this->invalid('Pilih 1 sampai 20 soal latihan.');
                }
                $items = [];
                foreach ($decoded as $row) {
                    if (! $row instanceof \stdClass) $this->invalid('Format daftar latihan tidak valid.');
                    $items[] = (array)$row;
                }
                $items = Validator::make(['items'=>$items], [
                    'items'=>['required','array','list','min:1','max:'.self::MAX_QUESTIONS],
                    'items.*'=>['required','array:version_id,weight_points'],
                    'items.*.version_id'=>['required','integer','min:1','distinct'],
                    // Reuse transport of examQuestions; value 1 is only a compatibility placeholder.
                    'items.*.weight_points'=>['required','integer','in:1'],
                ])->validate()['items'];
                $ids = array_map(fn ($row)=>(int)$row['version_id'], $items);
                if (count($ids) !== count(array_unique($ids))) $this->invalid('Versi soal tidak boleh duplikat.');
                $versions = QuestionVersion::query()->where('school_id',$package->school_id)
                    ->where('subject_id',$package->subject_id)->where('status',QuestionVersionStatus::Published->value)
                    ->whereNotNull('published_at')->whereIn('id',$ids)->get()->keyBy('id');
                if ($versions->count() !== count($ids)) $this->invalid('Salah satu versi soal latihan tidak tersedia atau belum dipublikasikan.');
                $questionIds = $versions->pluck('question_id')->all();
                if (count($questionIds) !== count(array_unique($questionIds))) $this->invalid('Pilih hanya satu versi untuk setiap soal latihan.');
                if (array_intersect($questionIds, $this->questions->assignedQuestionIds($version)) !== []) {
                    $this->invalid('Soal latihan tidak boleh sama dengan soal ujian utama, termasuk versi yang berbeda.');
                }
                // Validation is complete; both config and rows commit with the shared revision guard.
                $version->practice_config = ['schema_version'=>1,'required'=>true,
                    'duration_minutes'=>(int)$data['duration_minutes'],'instructions'=>$instructions];
                DB::table('exam_version_practice_questions')->where('school_id',$actor->school_id)
                    ->where('exam_version_id',$version->id)->delete();
                $now = now(); $rows = [];
                foreach ($ids as $index=>$versionId) {
                    $rows[] = ['school_id'=>$actor->school_id,'exam_version_id'=>$version->id,
                        'question_version_id'=>$versionId,'position'=>$index+1,'created_at'=>$now,'updated_at'=>$now];
                }
                DB::table('exam_version_practice_questions')->insert($rows);
            });
    }
}
