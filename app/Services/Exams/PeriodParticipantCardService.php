<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class PeriodParticipantCardService
{
    public function __construct(private ResultPublicationAccess $access) {}

    private function scoped(User $actor, string $role, callable $work): mixed
    {
        $schoolId = $this->access->requireRole($actor, $role);
        return DB::transaction(function () use ($actor, $role, $schoolId, $work) {
            $school = School::query()->lockForUpdate()->findOrFail($schoolId);
            $fresh = $this->access->requireFreshRole($actor, $schoolId, $role, true);
            return $work($school, $fresh);
        }, 3);
    }

    private function roster(int $schoolId, ?int $studentId)
    {
        return DB::table('exam_session_participants as r')
            ->join('exam_sessions as s', function ($j) {
                $j->on('s.id', '=', 'r.exam_session_id')->on('s.school_id', '=', 'r.school_id');
            })
            ->where('r.school_id', $schoolId)->whereNull('r.withdrawn_at')->where('s.status', 'scheduled')
            ->when($studentId !== null, fn ($q) => $q->where('r.student_id', $studentId));
    }

    public function periods(User $actor, string $role)
    {
        return $this->scoped($actor, $role, function ($school, $fresh) use ($role) {
            $ids = $this->roster($school->id, $role === 'student' ? $fresh->id : null)
                ->select('s.exam_period_id')->distinct();
            return DB::table('exam_periods')->where('school_id', $school->id)
                ->whereIn('id', $ids)->orderByDesc('starts_on')->orderByDesc('id')
                ->get(['id', 'name', 'starts_on', 'ends_on']);
        });
    }

    private function members(int $school, int $period, ?int $student, ?int $class)
    {
        return $this->roster($school, $student)->where('s.exam_period_id', $period)
            ->when($class !== null, fn ($q) => $q->where('r.school_class_id', $class))
            ->join('users as u', function ($j) {
                $j->on('u.id', '=', 'r.student_id')->on('u.school_id', '=', 'r.school_id');
            })->where('u.role', 'student')->select('r.student_id as id', 'u.name', 'u.nisn', 'u.participant_number')->distinct();
    }

    public function listing(User $actor, string $role, int $periodId, ?int $classId, int $page): array
    {
        return $this->scoped($actor, $role, function ($school, $fresh) use ($role, $periodId, $classId, $page) {
            $sid = (int) $school->id;
            abort_if($role === 'student' && $classId !== null, 403);
            $student = $role === 'student' ? (int) $fresh->id : null;
            $period = DB::table('exam_periods')->where('school_id', $sid)->where('id', $periodId)->first();
            abort_unless($period, 404);
            $classes = $role === 'admin' ? $this->roster($sid, null)->where('s.exam_period_id', $periodId)
                ->join('school_classes as c', function ($j) {
                    $j->on('c.id', '=', 'r.school_class_id')->on('c.school_id', '=', 'r.school_id');
                })->select('c.id', 'c.grade', 'c.name')->distinct()->orderBy('c.grade')->orderBy('c.name')->get() : collect();
            abort_if($classId !== null && !$classes->contains(fn ($c) => (int) $c->id === $classId), 404);
            $members = $this->members($sid, $periodId, $student, $classId);
            $cards = DB::query()->fromSub($members, 'members')->orderBy('name')->orderBy('id')->paginate(50, ['*'], 'page', $page);
            abort_if($role === 'student' && $cards->total() === 0, 404);
            return compact('period', 'classes', 'cards');
        });
    }

    public function cards(User $actor, string $role, int $periodId, ?int $studentId = null, ?int $classId = null, int $batch = 1): array
    {
        return $this->scoped($actor, $role, function ($school, $fresh) use ($role, $periodId, $studentId, $classId, $batch) {
            $sid = (int) $school->id;
            $studentId = $role === 'student' ? (int) $fresh->id : $studentId;
            $period = DB::table('exam_periods')->where('school_id', $sid)->where('id', $periodId)->first();
            abort_unless($period, 404);
            abort_if($role === 'student' && ($classId !== null || $batch !== 1), 403);
            abort_if($studentId !== null && $batch !== 1, 422);
            $selection = $this->members($sid, $periodId, $studentId, $classId);
            $members = DB::query()->fromSub($selection, 'members')->orderBy('name')->orderBy('id')
                ->forPage($batch, 50)->pluck('id');
            abort_if($members->isEmpty(), 404, 'Peserta tidak ditemukan.');
            $base = $this->roster($sid, null)->where('s.exam_period_id', $periodId)->whereIn('r.student_id', $members);
            $rows = (clone $base)->join('users as u', function ($j) {
                $j->on('u.id', '=', 'r.student_id')->on('u.school_id', '=', 'r.school_id');
            })->leftJoin('school_classes as c', function ($j) {
                $j->on('c.id', '=', 'r.school_class_id')->on('c.school_id', '=', 'r.school_id');
            })->where('u.role', 'student')->orderBy('u.name')->orderBy('r.student_id')
                ->orderBy('s.starts_at')->orderBy('s.id')->limit(20001)
                ->get(['r.student_id', 'u.name', 'u.nisn', 'u.participant_number', 'c.grade', 'c.name as class_name',
                    's.id as session_id', 's.name as session_name', 's.starts_at', 's.ends_at', 's.timezone']);
            abort_if($rows->count() > 20000 || $rows->pluck('student_id')->unique()->count() !== $members->count(), 409, 'Data peserta memerlukan peninjauan.');
            abort_unless($rows->count() === (clone $base)->count(), 409, 'Data kepesertaan tidak konsisten.');
            $sessions = $rows->pluck('session_id')->unique()->values();
            $exams = DB::table('exam_session_exams as e')
                ->join('exam_versions as v', function ($j) { $j->on('v.id', '=', 'e.exam_version_id')->on('v.school_id', '=', 'e.school_id'); })
                ->join('exam_packages as p', function ($j) { $j->on('p.id', '=', 'v.exam_package_id')->on('p.school_id', '=', 'v.school_id'); })
                ->join('subjects as m', function ($j) { $j->on('m.id', '=', 'p.subject_id')->on('m.school_id', '=', 'p.school_id'); })
                ->where('e.school_id', $sid)->where('p.exam_period_id', $periodId)->whereIn('e.exam_session_id', $sessions)
                ->orderBy('e.position')->limit(20001)
                ->get(['e.exam_session_id', 'e.position', 'e.main_minutes', 'e.practice_minutes', 'm.name as subject', 'v.title']);
            abort_if($exams->count() > 20000 || $exams->count() !== DB::table('exam_session_exams')->where('school_id', $sid)->whereIn('exam_session_id', $sessions)->count(), 409, 'Jadwal memerlukan peninjauan.');
            $bySession = $exams->groupBy('exam_session_id');
            $cards = $rows->groupBy('student_id')->map(function ($group) use ($bySession) {
                $first = $group->first();
                return ['id' => $first->student_id, 'name' => $first->name, 'nisn' => $first->nisn, 'participant_number' => $first->participant_number,
                    'sessions' => $group->map(function ($row) use ($bySession) {
                        $items = $bySession->get($row->session_id);
                        abort_if(!$items || $items->isEmpty(), 409, 'Jadwal ujian belum lengkap.');
                        return ['name' => $row->session_name, 'class' => $row->class_name === null ? 'Independen' : $row->grade . '-' . $row->class_name,
                            'start' => \Illuminate\Support\Carbon::parse($row->starts_at, 'UTC')->setTimezone($row->timezone)->format('d/m/Y H:i'),
                            'end' => \Illuminate\Support\Carbon::parse($row->ends_at, 'UTC')->setTimezone($row->timezone)->format('d/m/Y H:i'),
                            'timezone' => $row->timezone, 'exams' => $items];
                    })->values()];
            })->values();
            return compact('school', 'period', 'cards', 'classId', 'batch');
        });
    }
}
