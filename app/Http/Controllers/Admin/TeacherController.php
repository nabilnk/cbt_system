<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TeacherPasswordRequest;
use App\Http\Requests\TeacherRequest;
use App\Models\School;
use App\Services\Teachers\TeacherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class TeacherController extends Controller
{
    public function __construct(
        private readonly TeacherService $teachers
    ) {
    }

    private function school(Request $request): School
    {
        $school = $request->user()->school;

        Gate::authorize('manageMasterData', $school);

        return $school;
    }

    public function index(Request $request): View
    {
        $school = $this->school($request);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? '';

        $teachers = $school->teachers()
            ->withCount('teachingAssignments')
            ->when(
                $search !== '',
                function ($query) use ($search) {
                    $query->where(function ($query) use ($search) {
                        $query
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('email', 'like', '%'.$search.'%');
                    });
                }
            )
            ->when(
                $status !== '',
                fn ($query) => $query
                    ->where('is_active', $status === 'active')
            )
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.teachers.index', [
            'teachers' => $teachers,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(Request $request): View
    {
        $this->school($request);

        return view('admin.teachers.form', [
            'teacher' => null,
        ]);
    }

    public function store(
        TeacherRequest $request
    ): RedirectResponse {
        $teacher = $this->teachers->save(
            $this->school($request),
            $request->validated()
        );

        return redirect()
            ->route('admin.teachers.edit', $teacher->id)
            ->with('success', 'Akun Guru berhasil dibuat.');
    }

    public function edit(
        Request $request,
        int $teacher
    ): View {
        $school = $this->school($request);

        $record = $this->teachers->teacher(
            $school,
            $teacher
        );

        $assignments = $record->teachingAssignments()
            ->where('school_id', $school->id)
            ->with([
                'subject',
                'academicYear',
                'semester',
                'schoolClass',
            ])
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.teachers.form', [
            'teacher' => $record,

            'assignments' => $assignments,
            'independentPeriods' => \App\Models\ExamPeriod::query()->where('school_id', $school->id)
                ->where('calendar_mode','independent')->whereNull('archived_at')->orderBy('name')->get(),
            'independentAssignments' => \Illuminate\Support\Facades\DB::table('independent_teacher_assignments')
                ->where('school_id', $school->id)->where('teacher_id', $record->id)->get(),

            'subjects' => $school->subjects()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),

            'semesters' => $school->semesters()
                ->with('academicYear')
                ->orderByDesc('academic_year_id')
                ->orderBy('number')
                ->get(),

            'classes' => $school->schoolClasses()
                ->with('academicYear')
                ->where('is_active', true)
                ->orderByDesc('academic_year_id')
                ->orderBy('grade')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function update(
        TeacherRequest $request,
        int $teacher
    ): RedirectResponse {
        $this->teachers->save(
            $this->school($request),
            $request->validated(),
            $teacher
        );

        return redirect()
            ->route('admin.teachers.edit', $teacher)
            ->with('success', 'Akun Guru berhasil diperbarui.');
    }

    public function resetPassword(
        TeacherPasswordRequest $request,
        int $teacher
    ): RedirectResponse {
        $this->teachers->resetPassword(
            $this->school($request),
            $teacher,
            $request->validated('password')
        );

        return redirect()
            ->route('admin.teachers.edit', $teacher)
            ->with('success', 'Password Guru berhasil direset.');
    }
}
