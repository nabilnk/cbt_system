<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StudentRequest;
use App\Models\School;
use App\Services\Schools\LicenseService;
use App\Services\Students\StudentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function __construct(
        private readonly StudentService $students
    ) {
    }

    private function school(Request $request): School
    {
        $school = $request->user()->school;

        Gate::authorize('manageMasterData', $school);

        return $school;
    }

    public function index(
        Request $request,
        LicenseService $licenses
    ): View {
        $school = $this->school($request);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:active,inactive'],
            'school_class_id' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? '';

        $classId = isset($filters['school_class_id'])
            ? (int) $filters['school_class_id']
            : null;

        $yearId = $school->academicYears()
            ->where('is_active', true)
            ->value('id');

        $classes = $yearId === null
            ? collect()
            : $school->schoolClasses()
                ->where('academic_year_id', $yearId)
                ->orderBy('grade')
                ->orderBy('name')
                ->get();

        if ($classId !== null) {
            abort_unless(
                $classes->contains('id', $classId),
                404
            );
        }

        $students = $school->students()
            ->with([
                'enrollments' => fn ($query) => $query
                    ->where('academic_year_id', $yearId)
                    ->where('current_slot', 1)
                    ->with('schoolClass'),
            ])
            ->when(
                $search !== '',
                function ($query) use ($search) {
                    $query->where(function ($query) use ($search) {
                        $query
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhere('nisn', 'like', '%'.$search.'%')
                            ->orWhere('participant_number', 'like', '%'.$search.'%');
                    });
                }
            )
            ->when(
                $status !== '',
                fn ($query) => $query
                    ->where('is_active', $status === 'active')
            )
            ->when(
                $classId !== null,
                fn ($query) => $query->whereHas(
                    'enrollments',
                    fn ($query) => $query
                        ->where('academic_year_id', $yearId)
                        ->where('current_slot', 1)
                        ->where('school_class_id', $classId)
                )
            )
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.students.index', [
            'students' => $students,
            'search' => $search,
            'status' => $status,
            'classId' => $classId,
            'classes' => $classes,
            'license' => $licenses->summary($school),
        ]);
    }

    public function create(Request $request): View
    {
        $school = $this->school($request);
        if ($request->boolean('independent') || old('account_context') === 'independent') {
            return view('admin.students.independent', ['student' => null]);
        }

        return view('admin.students.form', [
            'student' => null,
            'classes' => $this->students
                ->activeClasses($school)
                ->orderBy('grade')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(
        StudentRequest $request
    ): RedirectResponse|\Illuminate\Http\Response {
        if ($request->validated('account_context') === 'independent') {
            $credentials = $this->students->createIndependent($this->school($request), $request->validated());
            return response()->view('admin.students.credentials', $credentials)
                ->header('Cache-Control', 'private, no-store, max-age=0');
        }
        $student = $this->students->create(
            $this->school($request),
            $request->validated()
        );

        return redirect()
            ->route('admin.students.edit', $student->id)
            ->with('success', 'Akun siswa berhasil dibuat.');
    }

    public function edit(
        Request $request,
        int $student
    ): View {
        $school = $this->school($request);

        $record = $this->students->student(
            $school,
            $student
        );
        if ($record->nisn === null && $record->participant_number !== null) {
            return view('admin.students.independent', ['student' => $record]);
        }

        return view('admin.students.form', [
            'student' => $record,

            'classes' => $this->students
                ->activeClasses($school)
                ->orderBy('grade')
                ->orderBy('name')
                ->get(),

            'currentEnrollment' => $this->students
                ->currentEnrollment($record),

            'history' => $record->enrollments()
                ->where('school_id', $school->id)
                ->with(['academicYear', 'schoolClass'])
                ->orderByDesc('id')
                ->paginate(10)
                ->withQueryString(),
        ]);
    }

    public function update(
        StudentRequest $request,
        int $student
    ): RedirectResponse {
        $this->students->update(
            $this->school($request),
            $student,
            $request->validated()
        );

        return back()->with(
            'success',
            'Akun siswa berhasil diperbarui.'
        );
    }

    public function resetPassword(
        StudentRequest $request,
        int $student
    ): RedirectResponse {
        $this->students->resetPassword(
            $this->school($request),
            $student,
            $request->validated('password')
        );

        return back()->with(
            'success',
            'Password siswa berhasil direset.'
        );
    }

    public function enrollment(
        StudentRequest $request,
        int $student
    ): RedirectResponse {
        $this->students->place(
            $this->school($request),
            $student,
            (int) $request->validated('school_class_id')
        );

        return back()->with(
            'success',
            'Penempatan kelas berhasil diperbarui.'
        );
    }
}
