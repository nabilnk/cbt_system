<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamSession;
use App\Models\School;
use App\Models\User;
use App\Services\Exams\ResultPublicationAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ExamParticipantCardController extends Controller
{
    public function __invoke(Request $request, int $session, ResultPublicationAccess $access)
    {
        $actor = $request->user();
        $schoolId = $access->requireRole($actor, 'admin');
        $input = $request->validate(['student' => ['nullable', 'integer', 'min:1']]);
        $studentId = isset($input['student']) ? (int) $input['student'] : null;

        $data = DB::transaction(function () use ($actor, $schoolId, $session, $studentId, $access) {
            $school = School::query()->lockForUpdate()->findOrFail($schoolId);
            $access->requireFreshRole($actor, $schoolId, 'admin', true);
            $examSession = ExamSession::query()->where('school_id', $schoolId)->findOrFail($session);
            abort_unless($examSession->status === 'scheduled', 409, 'Kartu hanya tersedia untuk sesi terjadwal.');

            if ($studentId !== null) {
                abort_unless(DB::table('exam_session_participants')->where('school_id', $schoolId)
                    ->where('exam_session_id', $session)->where('student_id', $studentId)->exists(), 404);
            }
            return (int) $examSession->exam_period_id;
        }, 3);

        return redirect()->route($studentId === null ? 'admin.exam-cards.index' : 'admin.exam-cards.print',
            $studentId === null ? ['period_id' => $data] : ['period' => $data, 'student' => $studentId])
            ->header('Cache-Control', 'private, no-store');
    }
}