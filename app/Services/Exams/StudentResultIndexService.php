<?php

namespace App\Services\Exams;

use App\Models\{ExamAttempt, School, User};
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final class StudentResultIndexService
{
    public function __construct(private ResultPublicationAccess $access) {}

    public function list(User $actor): LengthAwarePaginator
    {
        $school = $this->access->requireRole($actor, 'student');
        return DB::transaction(function () use ($actor, $school) {
            School::query()->lockForUpdate()->findOrFail($school);
            $fresh = $this->access->requireFreshRole($actor, $school, 'student', true);
            $page = ExamAttempt::query()->where('school_id', $school)
                ->where('student_id', $fresh->id)
                ->whereIn('status', [ExamAttempt::SUBMITTED, ExamAttempt::AUTO_SUBMITTED])
                ->whereNotNull('submitted_at')
                ->with(['examVersion' => fn ($q) => $q->where('school_id', $school),
                    'session' => fn ($q) => $q->where('school_id', $school)])
                ->orderByDesc('submitted_at')->orderByDesc('id')->paginate(20);
            $published = DB::table('exam_published_results')->where('school_id', $school)
                ->where('student_id', $fresh->id)
                ->whereIn('exam_attempt_id', $page->getCollection()->pluck('id')->all())
                ->distinct()->pluck('exam_attempt_id')->map(fn ($id) => (int) $id)->all();
            $individual = DB::table('exam_individual_publications')->where('school_id',$school)
                ->whereIn('exam_attempt_id',$page->getCollection()->pluck('id')->all())
                ->distinct()->pluck('exam_attempt_id')->map(fn ($id)=>(int)$id)->all();
            return $page->through(function (ExamAttempt $a) use ($published, $individual) {
                $enabled = in_array($a->examVersion?->exam_config['show_result'] ?? null, [true, 1, '1'], true);
                $official = ($a->examVersion?->exam_config['publication_mode'] ?? 'manual') === 'automatic'
                    ? $individual : $published;
                return [
                    'id' => (int) $a->id,
                    'title' => $a->examVersion?->title ?? 'Ujian',
                    'session' => $a->session?->name ?? 'Sesi ujian',
                    'submitted_at' => $a->submitted_at->setTimezone('UTC')->format('d/m/Y H:i:s'),
                    'can_check' => $enabled && $a->session !== null && in_array((int) $a->id, $official, true),
                ];
            });
        }, 3);
    }
}
