<?php

declare(strict_types=1);

namespace App\Services\Diagnostics;

use App\Models\ExamAttempt;
use App\Models\User;
use App\Services\Exams\ResultPublicationAccess;
use Illuminate\Support\Facades\DB;

final class AdminDashboardAnalytics
{
    public function __construct(private readonly ResultPublicationAccess $access) {}

    public function summarize(User $actor): array
    {
        $school = $this->access->requireRole($actor, 'admin');
        $fresh = User::query()->where('school_id', $school)->findOrFail($actor->id);
        $this->access->requireRole($fresh, 'admin');

        $scoped = static fn (string $table) => DB::table($table)->where('school_id', $school);
        $sessions = $scoped('exam_sessions')->select('status')
            ->selectRaw('COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $attempts = $scoped('exam_attempts')->select('status')
            ->selectRaw('COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $totalAttempts = (int) $attempts->sum();
        $submitted = (int) $attempts->get(ExamAttempt::SUBMITTED, 0)
            + (int) $attempts->get(ExamAttempt::AUTO_SUBMITTED, 0);
        return [
            'students' => $scoped('users')->where('role', 'student')->count(),
            'teachers' => $scoped('users')->where('role', 'teacher')->count(),
            'classes' => $scoped('school_classes')->count(),
            'questions' => $scoped('questions')->count(),
            'periods' => $scoped('exam_periods')->count(),
            'packages' => $scoped('exam_packages')->count(),
            'sessions' => (int) $sessions->sum(),
            'session_status' => [
                'Rencana' => (int) $sessions->get('draft', 0),
                'Terjadwal' => (int) $sessions->get('scheduled', 0),
                'Dibatalkan' => (int) $sessions->get('cancelled', 0),
                'Lainnya' => (int) $sessions->sum() - (int) $sessions->get('draft', 0)
                    - (int) $sessions->get('scheduled', 0) - (int) $sessions->get('cancelled', 0),
            ],
            'attempts' => $totalAttempts,
            'submitted' => $submitted,
            'in_progress' => (int) $attempts->get(ExamAttempt::IN_PROGRESS, 0),
            'completion_percent' => $totalAttempts === 0 ? null : round(100 * $submitted / $totalAttempts, 1),
            'published_versions' => $scoped('exam_result_publications')->distinct()->count('exam_version_id'),
        ];
    }
}