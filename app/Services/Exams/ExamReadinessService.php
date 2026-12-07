<?php

namespace App\Services\Exams;

use App\Enums\QuestionVersionStatus;
use App\Models\{ExamPackage, ExamVersion, User};
use App\Services\Questions\QuestionPublicationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamReadinessService
{
    public function __construct(private readonly ExamConfigurationService $configuration,
        private readonly ExamQuestionService $questions,
        private readonly QuestionPublicationService $publication) {}

    private function invalid(string $message): never
    { throw ValidationException::withMessages(['package'=>$message]); }

    public function assertLicense(User $actor, string $through): void
    {
        // Use the existing School::license relation. Dates are inclusive in the school's timezone.
        $license = $actor->school->license()->first();
        $today = now($actor->school->timezone)->format('Y-m-d');
        if (! $license || ! $license->expires_on ||
            $license->expires_on->format('Y-m-d') < max($today, $through)) {
            throw ValidationException::withMessages(['license'=>'Lisensi sekolah harus berlaku sampai akhir jadwal sesi.']);
        }
    }

    // Internal only: callers obtain tenant-scoped records under the school lock.
    public function validate(User $actor, ExamPackage $package, ExamVersion $version): void
    {
        abort_unless($actor->isAdmin() && $actor->canAccessSchool() &&
            (int)$package->school_id === (int)$actor->school_id &&
            (int)$version->school_id === (int)$actor->school_id &&
            (int)$version->exam_package_id === (int)$package->id, 403);
        $period = $package->period;
        if ($period->isArchived() || ! $package->subject->is_active ||
            $period->starts_on->format('Y-m-d') < $period->semester->starts_on->format('Y-m-d') ||
            $period->ends_on->format('Y-m-d') > $period->semester->ends_on->format('Y-m-d')) {
            $this->invalid('Periode atau mata pelajaran tidak tersedia.');
        }
        if (! is_string($version->title) || trim($version->title)==='' || mb_strlen($version->title)>150 ||
            ($version->description!==null && (!is_string($version->description) || mb_strlen($version->description)>5000))) {
            $this->invalid('Informasi paket tidak valid.');
        }
        // Reuse exactly the configuration rules from 4.2; compare canonical JSON without depending on MySQL key order.
        $this->configuration->validateStored($version, $period);
        $practice = $version->practice_config;
        if (!is_array($practice) || count($practice)!==4 || ($practice['schema_version']??null)!==1 ||
            !is_bool($practice['required']??null) || !is_int($practice['duration_minutes']??null) ||
            ($practice['required'] ? ($practice['duration_minutes']<1 || $practice['duration_minutes']>ExamPracticeService::MAX_MINUTES) : $practice['duration_minutes']!==0) ||
            !is_string($practice['instructions']??null) || mb_strlen($practice['instructions'])>5000 ||
            preg_match('/[^\s\p{Z}]/u',$practice['instructions'])!==1) {
            $this->invalid('Lengkapi konfigurasi latihan wajib.');
        }
        $identities=[];
        foreach ([false,true] as $isPractice) {
            $rows=($isPractice?$version->practiceAssignments():$version->questionAssignments())
                ->with(['questionVersion.question.subject','questionVersion.options','questionVersion.stimulus'])->get();
            if ($isPractice && !$practice['required']) {
                if ($rows->isNotEmpty()) $this->invalid('Latihan nonaktif tidak boleh memiliki soal.');
                continue;
            }
            $max=$isPractice?ExamPracticeService::MAX_QUESTIONS:ExamQuestionService::MAX_QUESTIONS;
            if ($rows->isEmpty() || $rows->count()>$max || $rows->pluck('position')->all()!==range(1,$rows->count())) {
                $this->invalid('Jumlah atau urutan soal utama/latihan tidak valid.');
            }
            foreach ($rows as $row) {
                $qv=$row->questionVersion;
                $q=$qv?->question;
                if (!$qv || !$q || (int)$row->school_id!==(int)$actor->school_id ||
                    (int)$qv->school_id!==(int)$actor->school_id || (int)$q->school_id!==(int)$actor->school_id ||
                    (int)$qv->subject_id!==(int)$package->subject_id || (int)$q->subject_id!==(int)$package->subject_id ||
                    $qv->status!==QuestionVersionStatus::Published || $qv->published_at===null ||
                    isset($identities[$q->id])) {
                    $this->invalid('Referensi soal tidak valid, belum terbit, atau duplikat/bertumpang tindih.');
                }
                if (!$isPractice && (!is_int($row->weight_points) || $row->weight_points<1 || $row->weight_points>1000)) {
                    $this->invalid('Bobot soal tidak valid.');
                }
                $identities[$q->id]=true;
                // Existing 3.6 validator checks six scoring contracts, rich text, stimulus and referenced private files.
                $this->publication->validate($q,$qv);
            }
        }
        $issues=$this->questions->compositionIssues($version);
        if ($issues!==[]) $this->invalid(implode(' ', $issues));
    }
}