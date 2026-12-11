<?php

namespace App\Services\Teachers;

use App\Models\{ExamPeriod, School, User};
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IndependentTeacherAssignments
{
    public function effective(User $teacher): Builder
    {
        abort_unless($teacher->isTeacher() && $teacher->canAccessSchool(), 403);
        return DB::table('independent_teacher_assignments as assignment')
            ->join('exam_periods as period', function ($join) {
                $join->on('period.id', '=', 'assignment.exam_period_id')->on('period.school_id', '=', 'assignment.school_id');
            })
            ->join('users as teacher', function ($join) {
                $join->on('teacher.id', '=', 'assignment.teacher_id')->on('teacher.school_id', '=', 'assignment.school_id');
            })
            ->join('subjects as subject', function ($join) {
                $join->on('subject.id', '=', 'assignment.subject_id')->on('subject.school_id', '=', 'assignment.school_id');
            })
            ->where('teacher.role', 'teacher')->where('teacher.is_active', true)->where('subject.is_active', true)
            ->where('assignment.school_id', $teacher->school_id)
            ->where('assignment.teacher_id', $teacher->id)
            ->where('assignment.is_active', true)
            ->where('period.calendar_mode', 'independent')->whereNull('period.archived_at');
    }

    public function save(User $actor, int $teacherId, array $data): void
    {
        abort_unless($actor->isAdmin() && $actor->canAccessSchool(), 403);
        DB::transaction(function () use ($actor, $teacherId, $data) {
            $school = School::query()->lockForUpdate()->findOrFail($actor->school_id);
            $admin = $school->users()->findOrFail($actor->id);
            $admin->setRelation('school', $school);
            abort_unless($admin->isAdmin() && $admin->canAccessSchool(), 403);
            $teacher = $school->users()->where('role','teacher')->findOrFail($teacherId);
            $period = ExamPeriod::query()->where('school_id', $school->id)->where('calendar_mode','independent')
                ->findOrFail($data['exam_period_id']);
            $active = (bool) $data['is_active'];
            $subject = $school->subjects()->findOrFail($data['subject_id']);
            if ($active && (!$teacher->is_active || $period->isArchived() || !$subject->is_active)) {
                throw ValidationException::withMessages(['exam_period_id' => 'Guru, periode, dan mata pelajaran harus aktif.']);
            }
            $scope = ['school_id'=>$school->id, 'teacher_id'=>$teacher->id, 'exam_period_id'=>$period->id, 'subject_id'=>$subject->id];
            DB::table('independent_teacher_assignments')->upsert([$scope + [
                'is_active'=>$active,'created_at'=>now(),'updated_at'=>now(),
            ]], array_keys($scope), ['is_active','updated_at']);
        }, 3);
    }
}
