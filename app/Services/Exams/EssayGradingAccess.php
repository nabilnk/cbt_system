<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Models\ExamAttempt;
use App\Models\ExamAttemptQuestion;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class EssayGradingAccess
{
    public function actor(User $actor): User
    {
        abort_unless(config('app.timezone') === 'UTC' && date_default_timezone_get() === 'UTC', 503);
        $fresh = User::query()->where('school_id', $actor->school_id)->find($actor->id);
        abort_unless($fresh && ($fresh->isAdmin() || $fresh->isTeacher()) && $fresh->canAccessSchool(), 403);
        return $fresh;
    }

    private function essays(?string $status = null): Builder
    {
        $query = DB::table('exam_attempt_questions as eq')
            ->join('question_versions as qv', function ($j) {
                $j->on('qv.id', '=', 'eq.question_version_id')->on('qv.school_id', '=', 'eq.school_id');
            })
            ->join('questions as q', function ($j) {
                $j->on('q.id', '=', 'qv.question_id')->on('q.school_id', '=', 'qv.school_id');
            })
            ->whereColumn('eq.school_id', 'a.school_id')
            ->whereColumn('eq.exam_attempt_id', 'a.id')
            ->where('q.type', 'essay');
        if ($status !== null) {
            $query->where('eq.evaluation_status', $status);
        }
        return $query;
    }

    private function visible(User $actor): Builder
    {
        $query = DB::table('exam_attempts as a')
            ->join('exam_sessions as s', function ($j) {
                $j->on('s.id', '=', 'a.exam_session_id')->on('s.school_id', '=', 'a.school_id');
            })
            ->join('exam_versions as v', function ($j) {
                $j->on('v.id', '=', 'a.exam_version_id')->on('v.school_id', '=', 'a.school_id');
            })
            ->join('exam_packages as p', function ($j) {
                $j->on('p.id', '=', 'v.exam_package_id')->on('p.school_id', '=', 'v.school_id');
            })
            ->join('exam_periods as ep', function ($j) {
                $j->on('ep.id', '=', 'p.exam_period_id')->on('ep.school_id', '=', 'p.school_id');
            })
            ->join('exam_session_participants as r', function ($j) {
                $j->on('r.exam_session_id', '=', 's.id')->on('r.school_id', '=', 's.school_id')
                    ->on('r.student_id', '=', 'a.student_id');
            })
            ->join('users as u', function ($j) {
                $j->on('u.id', '=', 'a.student_id')->on('u.school_id', '=', 'a.school_id');
            })
            ->leftJoin('school_classes as c', function ($j) {
                $j->on('c.id', '=', 'r.school_class_id')->on('c.school_id', '=', 'r.school_id');
            })
            ->where('a.school_id', $actor->school_id)
            ->whereNull('r.withdrawn_at')
            ->whereIn('a.status', [ExamAttempt::SUBMITTED, ExamAttempt::AUTO_SUBMITTED])
            ->whereNotNull('a.submitted_at')
            ->where('a.evaluation_status', ExamAttempt::EVALUATION_COMPLETED)
            ->whereNotNull('a.evaluated_at')
            ->whereNull('a.evaluation_error_code')
            ->where('s.status', 'scheduled')
            ->where(fn (Builder $q) => $q->where('s.ends_at', '<=', now('UTC'))
                ->orWhere('v.exam_config->publication_mode', 'automatic'))
            ->where('v.status', 'published')
            ->whereNotNull('v.published_at')
            ->whereColumn('v.draft_revision', 'a.planned_revision')
            ->whereColumn('p.exam_period_id', 's.exam_period_id')
            ->where(fn (Builder $q) => $q->whereColumn('c.academic_year_id', 'ep.academic_year_id')
                ->orWhere(fn (Builder $independent) => $independent->where('ep.calendar_mode', 'independent')->whereNull('r.school_class_id')))
            ->whereExists(function (Builder $q) {
                $q->selectRaw('1')->from('exam_session_exams as se')
                    ->whereColumn('se.school_id', 'a.school_id')
                    ->whereColumn('se.exam_session_id', 'a.exam_session_id')
                    ->whereColumn('se.exam_version_id', 'a.exam_version_id')
                    ->whereColumn('se.planned_revision', 'a.planned_revision');
            })
            ->whereExists($this->essays()->selectRaw('1'));

        if ($actor->isTeacher()) {
            $query->where(function (Builder $query) use ($actor) {
                $query->whereExists(function (Builder $q) use ($actor) {
                $q->selectRaw('1')->from('teacher_assignments as ta')
                    ->where('ta.teacher_id', $actor->id)->where('ta.is_active', true)
                    ->whereColumn('ta.school_id', 'a.school_id')
                    ->whereColumn('ta.subject_id', 'p.subject_id')
                    ->whereColumn('ta.academic_year_id', 'ep.academic_year_id')
                    ->whereColumn('ta.semester_id', 'ep.semester_id')
                    ->whereColumn('ta.school_class_id', 'r.school_class_id');
                })->orWhereExists(app(\App\Services\Teachers\IndependentTeacherAssignments::class)->effective($actor)
                    ->selectRaw('1')->whereColumn('assignment.exam_period_id', 'ep.id')
                    ->whereColumn('assignment.subject_id', 'p.subject_id'));
            });
        }
        return $query;
    }

    private function projection(Builder $query): Builder
    {
        return $query->select([
            'a.id', 'a.exam_session_id', 'a.exam_version_id', 'a.submitted_at',
            's.name as session_name', 's.timezone', 'v.title as exam_title',
            'u.name as student_name', 'u.nisn', 'u.participant_number', 'c.grade as class_grade', 'c.name as class_name',
        ])->selectSub($this->essays()->selectRaw('COUNT(*)'), 'essay_count')
            ->selectSub($this->essays(ExamAttemptQuestion::EVALUATED)->selectRaw('COUNT(*)'), 'graded_count');
    }

    public function listing(User $actor, array $filters): array
    {
        $base = $this->visible($this->actor($actor));
        $sessions = (clone $base)->select('s.id', 's.name')->distinct()->orderBy('s.name')->get();
        $exams = (clone $base)->select('v.id', 'v.title')->distinct()->orderBy('v.title')->get();
        $query = clone $base;
        if (!empty($filters['session'])) {
            $query->where('a.exam_session_id', $filters['session']);
        }
        if (!empty($filters['exam'])) {
            $query->where('a.exam_version_id', $filters['exam']);
        }
        if (!empty($filters['search'])) {
            $search = trim($filters['search']);
            $query->where(function (Builder $q) use ($search) {
                $q->where('u.name', 'like', '%'.$search.'%')->orWhere('u.nisn', 'like', '%'.$search.'%')
                    ->orWhere('u.participant_number','like','%'.$search.'%');
            });
        }
        if (($filters['status'] ?? null) === 'pending') {
            $query->whereExists($this->essays()->where(function (Builder $q) {
                $q->whereNull('eq.evaluation_status')->orWhere('eq.evaluation_status', '<>', ExamAttemptQuestion::EVALUATED);
            })->selectRaw('1'));
        } elseif (($filters['status'] ?? null) === 'completed') {
            $query->whereNotExists($this->essays()->where(function (Builder $q) {
                $q->whereNull('eq.evaluation_status')->orWhere('eq.evaluation_status', '<>', ExamAttemptQuestion::EVALUATED);
            })->selectRaw('1'));
        }
        $attempts = $this->projection($query)->orderByDesc('a.submitted_at')->orderByDesc('a.id')->paginate(20)->withQueryString();
        return compact('attempts', 'sessions', 'exams', 'filters');
    }

    public function record(User $actor, int $attemptId): object
    {
        $record = $this->projection($this->visible($this->actor($actor)))
            ->where('a.id', $attemptId)->first();
        abort_unless($record, 404);
        return $record;
    }
}
