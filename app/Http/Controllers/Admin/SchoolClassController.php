<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SchoolClassRequest;
use App\Models\School;
use App\Services\Academic\MasterCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SchoolClassController extends Controller
{
    public function __construct(
        private readonly MasterCatalogService $catalog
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
            'q' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', 'in:active,inactive'],
            'academic_year_id' => [
                'nullable',
                'integer',
                'min:1',
            ],
        ]);

        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? '';

        $yearId = isset($filters['academic_year_id'])
            ? (int) $filters['academic_year_id']
            : null;

        if ($yearId !== null) {
            $school->academicYears()->findOrFail($yearId);
        }

        $records = $school->schoolClasses()
            ->with('academicYear')
            ->withCount([
                'teacherAssignments',
                'studentEnrollments',
            ])
            ->when(
                $yearId !== null,
                fn($query) => $query
                    ->where('academic_year_id', $yearId)
            )
            ->when(
                $search !== '',
                function ($query) use ($search) {
                    $query->where(function ($query) use ($search) {
                        $query->where(
                            'name',
                            'like',
                            '%' . $search . '%'
                        );

                        if (ctype_digit($search)) {
                            $query->orWhere(
                                'grade',
                                (int) $search
                            );
                        }

                        if (
                            preg_match(
                                '/\A(\d{1,2})-(.+)\z/',
                                $search,
                                $parts
                            )
                        ) {
                            $query->orWhere(
                                function ($query) use ($parts) {
                                    $query
                                        ->where('grade', (int) $parts[1])
                                        ->where(
                                            'name',
                                            'like',
                                            '%' . $parts[2] . '%'
                                        );
                                }
                            );
                        }
                    });
                }
            )
            ->when(
                $status !== '',
                fn($query) => $query
                    ->where('is_active', $status === 'active')
            )
            ->orderByDesc('academic_year_id')
            ->orderBy('grade')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.master-data.index', [
            'kind' => 'class',
            'records' => $records,
            'search' => $search,
            'status' => $status,
            'yearId' => $yearId,

            'years' => $school->academicYears()
                ->orderByDesc('starts_on')
                ->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $school = $this->school($request);

        return view('admin.master-data.form', [
            'kind' => 'class',
            'record' => null,

            'years' => $school->academicYears()
                ->orderByDesc('starts_on')
                ->get(),

            'defaultYearId' => $school->academicYears()
                ->where('is_active', true)
                ->value('id'),
        ]);
    }

    public function store(
        SchoolClassRequest $request
    ): RedirectResponse {
        $this->catalog->saveSchoolClass(
            $this->school($request),
            $request->validated()
        );

        return redirect()
            ->route('admin.school-classes.index')
            ->with('success', 'Kelas berhasil ditambahkan.');
    }

    public function edit(
        Request $request,
        int $schoolClass
    ): View {
        $record = $this->catalog->schoolClass(
            $this->school($request),
            $schoolClass
        );

        $record->load('academicYear');

        return view('admin.master-data.form', [
            'kind' => 'class',
            'record' => $record,
        ]);
    }

    public function update(
        SchoolClassRequest $request,
        int $schoolClass
    ): RedirectResponse {
        $this->catalog->saveSchoolClass(
            $this->school($request),
            $request->validated(),
            $schoolClass
        );

        return redirect()
            ->route('admin.school-classes.index')
            ->with('success', 'Kelas berhasil diperbarui.');
    }

    public function destroy(
        Request $request,
        int $schoolClass
    ): RedirectResponse {
        $this->catalog->deleteSchoolClass(
            $this->school($request),
            $schoolClass
        );

        return redirect()
            ->route('admin.school-classes.index')
            ->with('success', 'Kelas berhasil dihapus.');
    }
}