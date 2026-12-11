<?php

namespace App\Services\Exams;

use App\Models\{ExamSession, ExamVersion, School, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ScoringCohortClosure
{
    public function __construct(private ResultPublicationAccess $access) {}

    public function records(int $school, array $versionIds)
    {
        return DB::table('exam_scoring_cohort_closures')->where('school_id',$school)->whereIn('exam_version_id',$versionIds);
    }

    public function assertOpen(int $school, array $versionIds): void
    {
        if ($this->records($school,$versionIds)->exists()) {
            throw ValidationException::withMessages(['session'=>'Kelompok penilaian sudah ditutup. Gunakan versi paket lain.']);
        }
    }

    public function manifest(int $school, int $version): array
    {
        $sessions = ExamSession::query()->where('school_id',$school)->where('status','scheduled')
            ->whereHas('exams', fn ($q) => $q->where('school_id',$school)->where('exam_version_id',$version))
            ->orderBy('id')->pluck('id')->map(fn ($id)=>(int)$id)->all();
        $members = DB::table('exam_session_participants')->where('school_id',$school)->whereIn('exam_session_id',$sessions)
            ->whereNull('withdrawn_at')->orderBy('exam_session_id')->orderBy('student_id')
            ->get(['exam_session_id','student_id','school_class_id'])->map(fn ($row) => [
                (int)$row->exam_session_id,(int)$row->student_id,$row->school_class_id === null ? null : (int)$row->school_class_id,
            ])->all();
        return ['sessions'=>$sessions,'members'=>$members];
    }

    public function close(User $actor, int $period, int $package, int $version): void
    {
        $school = $this->access->requireRole($actor,'admin');
        DB::transaction(function () use ($actor,$school,$period,$package,$version) {
            School::query()->lockForUpdate()->findOrFail($school);
            $admin = $this->access->requireFreshRole($actor,$school,'admin',true);
            $record = ExamVersion::query()->where('school_id',$school)->where('exam_package_id',$package)
                ->where('status','published')->whereNotNull('published_at')
                ->whereHas('examPackage',fn ($q) => $q->where('school_id',$school)->where('exam_period_id',$period))->findOrFail($version);
            if (($record->exam_config['publication_mode'] ?? null) !== 'cohort') {
                throw ValidationException::withMessages(['version'=>'Versi ini tidak memakai penutupan kelompok.']);
            }
            if ($this->records($school,[$version])->exists()) {
                return;
            }
            $manifest = $this->manifest($school,$version);
            $draft = ExamSession::query()->where('school_id',$school)->where('status','draft')
                ->whereHas('exams',fn ($q) => $q->where('exam_version_id',$version))->exists();
            if ($draft || !$manifest['members']) {
                throw ValidationException::withMessages(['version'=>'Tetapkan atau batalkan seluruh rencana sesi dan lengkapi daftar peserta terlebih dahulu.']);
            }
            DB::table('exam_scoring_cohort_closures')->insert(['school_id'=>$school,'exam_version_id'=>$version,
                'closed_by'=>$admin->id,'manifest'=>json_encode($manifest,JSON_THROW_ON_ERROR),'closed_at'=>now('UTC')]);
        },3);
    }
}
