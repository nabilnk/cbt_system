<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AcademicYearRequest;
use App\Models\School;
use App\Services\Academic\AcademicCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AcademicYearController extends Controller
{
    public function __construct(
        private readonly AcademicCalendarService $calendar
    ) {
    }

    private function school(Request $request): School
    {
        $school = $request->user()->school;

        Gate::authorize(
            'manageAcademicCalendar',
            $school
        );

        return $school;
    }

    public function index(Request $request): View
    {
        $school = $this->school($request);

        $filters = $request->validate([
            'q' => [
                'nullable',
                'string',
                'max:30',
            ],
            'status' => [
                'nullable',
                'in:active,inactive',
            ],
        ]);

        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? '';

        $years = $school->academicYears()
            ->withCount([
                'semesters',
                'schoolClasses',
            ])
            ->when(
                $search !== '',
                fn($query) => $query
                    ->where('label', 'like', '%' . $search . '%')
            )
            ->when(
                $status !== '',
                fn($query) => $query
                    ->where('is_active', $status === 'active')
            )
            ->orderByDesc('starts_on')
            ->paginate(10)
            ->withQueryString();

        return view('admin.academic-years.index', [
            'years' => $years,
            'current' => $this->calendar->current($school),
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(Request $request): View
    {
        $this->school($request);

        return view('admin.academic-years.form', [
            'year' => null,
        ]);
    }

    public function store(
        AcademicYearRequest $request
    ): RedirectResponse {
        $year = $this->calendar->saveYear(
            $this->school($request),
            $request->validated()
        );

        return redirect()
            ->route('admin.academic-years.edit', $year->id)
            ->with('success', 'Tahun ajaran berhasil dibuat.');
    }

    public function edit(
        Request $request,
        int $year
    ): View {
        $record = $this->calendar->year(
            $this->school($request),
            $year
        );

        $record->load([
            'semesters' => fn($query) => $query
                ->withCount('teacherAssignments')
                ->orderBy('number'),
        ]);

        return view('admin.academic-years.form', [
            'year' => $record,
        ]);
    }

    public function update(
        AcademicYearRequest $request,
        int $year
    ): RedirectResponse {
        $this->calendar->saveYear(
            $this->school($request),
            $request->validated(),
            $year
        );

        return redirect()
            ->route('admin.academic-years.edit', $year)
            ->with('success', 'Tahun ajaran berhasil diperbarui.');
    }

    public function activate(
        Request $request,
        int $year
    ): RedirectResponse {
        $this->calendar->activateYear(
            $this->school($request),
            $year
        );

        return back()->with(
            'success',
            'Tahun ajaran berhasil diaktifkan.'
        );
    }

    public function destroy(
        Request $request,
        int $year
    ): RedirectResponse {
        $this->calendar->deleteYear(
            $this->school($request),
            $year
        );

        return redirect()
            ->route('admin.academic-years.index')
            ->with('success', 'Tahun ajaran berhasil dihapus.');
    }
}