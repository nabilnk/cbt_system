<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SemesterRequest;
use App\Models\School;
use App\Services\Academic\AcademicCalendarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SemesterController extends Controller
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

    public function create(
        Request $request,
        int $year
    ): View {
        $record = $this->calendar->year(
            $this->school($request),
            $year
        );

        return view('admin.semesters.form', [
            'year' => $record,
            'semester' => null,
        ]);
    }

    public function store(
        SemesterRequest $request,
        int $year
    ): RedirectResponse {
        $this->calendar->saveSemester(
            $this->school($request),
            $year,
            $request->validated()
        );

        return redirect()
            ->route('admin.academic-years.edit', $year)
            ->with('success', 'Semester berhasil dibuat.');
    }

    public function edit(
        Request $request,
        int $year,
        int $semester
    ): View {
        $school = $this->school($request);

        $record = $this->calendar->year($school, $year);

        return view('admin.semesters.form', [
            'year' => $record,
            'semester' => $this->calendar->semester(
                $school,
                $record,
                $semester
            ),
        ]);
    }

    public function update(
        SemesterRequest $request,
        int $year,
        int $semester
    ): RedirectResponse {
        $this->calendar->saveSemester(
            $this->school($request),
            $year,
            $request->validated(),
            $semester
        );

        return redirect()
            ->route('admin.academic-years.edit', $year)
            ->with('success', 'Semester berhasil diperbarui.');
    }

    public function activate(
        Request $request,
        int $year,
        int $semester
    ): RedirectResponse {
        $this->calendar->activateSemester(
            $this->school($request),
            $year,
            $semester
        );

        return back()->with(
            'success',
            'Semester berhasil diaktifkan.'
        );
    }

    public function destroy(
        Request $request,
        int $year,
        int $semester
    ): RedirectResponse {
        $this->calendar->deleteSemester(
            $this->school($request),
            $year,
            $semester
        );

        return redirect()
            ->route('admin.academic-years.edit', $year)
            ->with('success', 'Semester berhasil dihapus.');
    }
}