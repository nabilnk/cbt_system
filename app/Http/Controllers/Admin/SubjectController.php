<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SubjectRequest;
use App\Models\School;
use App\Services\Academic\MasterCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SubjectController extends Controller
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
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? '';

        $records = $school->subjects()
            ->withCount([
                'teacherAssignments',
                'questions',
                'questionStimuli',
            ])
            ->when(
                $search !== '',
                function ($query) use ($search) {
                    $query->where(function ($query) use ($search) {
                        $query
                            ->where('code', 'like', '%' . $search . '%')
                            ->orWhere('name', 'like', '%' . $search . '%');
                    });
                }
            )
            ->when(
                $status !== '',
                fn($query) => $query
                    ->where('is_active', $status === 'active')
            )
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.master-data.index', [
            'kind' => 'subject',
            'records' => $records,
            'search' => $search,
            'status' => $status,
        ]);
    }

    public function create(Request $request): View
    {
        $this->school($request);

        return view('admin.master-data.form', [
            'kind' => 'subject',
            'record' => null,
        ]);
    }

    public function store(
        SubjectRequest $request
    ): RedirectResponse {
        $this->catalog->saveSubject(
            $this->school($request),
            $request->validated()
        );

        return redirect()
            ->route('admin.subjects.index')
            ->with(
                'success',
                'Mata pelajaran berhasil ditambahkan.'
            );
    }

    public function edit(
        Request $request,
        int $subject
    ): View {
        $record = $this->catalog->subject(
            $this->school($request),
            $subject
        );

        return view('admin.master-data.form', [
            'kind' => 'subject',
            'record' => $record,
        ]);
    }

    public function update(
        SubjectRequest $request,
        int $subject
    ): RedirectResponse {
        $this->catalog->saveSubject(
            $this->school($request),
            $request->validated(),
            $subject
        );

        return redirect()
            ->route('admin.subjects.index')
            ->with(
                'success',
                'Mata pelajaran berhasil diperbarui.'
            );
    }

    public function destroy(
        Request $request,
        int $subject
    ): RedirectResponse {
        $this->catalog->deleteSubject(
            $this->school($request),
            $subject
        );

        return redirect()
            ->route('admin.subjects.index')
            ->with(
                'success',
                'Mata pelajaran berhasil dihapus.'
            );
    }
}