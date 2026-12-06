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
            $fresh = User::query()->where('school_id', $schoolId)->findOrFail($actor->id);
            $access->requireRole($fresh, 'admin');
            $examSession = ExamSession::query()->where('school_id', $schoolId)->findOrFail($session);
            abort_unless($examSession->status === 'scheduled', 409, 'Kartu hanya tersedia untuk sesi terjadwal.');

            $roster = DB::table('exam_session_participants')
                ->where('school_id', $schoolId)->where('exam_session_id', $session);
            if ($studentId !== null) {
                $roster->where('student_id', $studentId);
            }
            $members = $roster->orderBy('student_id')->limit(2001)->get(['student_id']);
            abort_if($members->isEmpty(), 404, 'Peserta tidak ditemukan.');
            abort_if($members->count() > 2000, 409, 'Jumlah peserta melebihi batas cetak.');
            $ids = $members->pluck('student_id')->map(fn ($id) => (int) $id)->all();
            abort_unless(count(array_unique($ids)) === count($ids), 409, 'Data peserta memerlukan peninjauan.');
            $users = User::query()->where('school_id', $schoolId)->whereIn('id', $ids)
                ->get(['id', 'name', 'role'])->keyBy('id');
            $cards = [];
            foreach ($ids as $id) {
                $user = $users->get($id);
                abort_unless($user !== null, 409, 'Data peserta memerlukan peninjauan.');
                $role = $user->role instanceof \BackedEnum ? $user->role->value : $user->role;
                abort_unless($role === 'student', 409, 'Data peserta memerlukan peninjauan.');
                $cards[] = ['id' => $id, 'name' => $user->name];
            }
            return [
                'schoolName' => $school->name,
                'sessionId' => (int) $examSession->id,
                'sessionName' => $examSession->name,
                'startsAt' => $examSession->starts_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
                'endsAt' => $examSession->ends_at->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i'),
                'cards' => $cards,
            ];
        }, 3);

        return response()->view('admin.exam-cards.print', $data)->header('Cache-Control', 'private, no-store');
    }
}