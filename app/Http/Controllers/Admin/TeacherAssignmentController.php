<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\TeacherAssignmentRequest;
use App\Models\School;
use App\Services\Teachers\TeacherAssignmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TeacherAssignmentController extends Controller
{
    public function __construct(
        private readonly TeacherAssignmentService $assignments
    ) {
    }

    private function school(Request $request): School
    {
        $school = $request->user()->school;

        Gate::authorize('manageMasterData', $school);

        return $school;
    }

    public function store(
        TeacherAssignmentRequest $request,
        int $teacher
    ): RedirectResponse {
        $this->assignments->create(
            $this->school($request),
            $teacher,
            $request->validated()
        );

        return redirect()
            ->route('admin.teachers.edit', $teacher)
            ->with(
                'success',
                'Penugasan Guru berhasil ditambahkan.'
            );
    }

    public function independent(Request $request, int $teacher, \App\Services\Teachers\IndependentTeacherAssignments $assignments): RedirectResponse
    {
        $this->school($request);
        $data = $request->validate([
            'exam_period_id'=>['required','integer','min:1'],
            'subject_id'=>['required','integer','min:1'],
            'is_active'=>['required','boolean'],
        ]);
        $assignments->save($request->user(), $teacher, $data);
        return redirect()->route('admin.teachers.edit', $teacher)->with('success', 'Penugasan independen disimpan.');
    }

    public function updateStatus(
        Request $request,
        int $teacher,
        int $assignment
    ): RedirectResponse {
        $school = $this->school($request);

        $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $this->assignments->setStatus(
            $school,
            $teacher,
            $assignment,
            $request->boolean('is_active')
        );

        return redirect()
            ->route('admin.teachers.edit', $teacher)
            ->with(
                'success',
                'Status penugasan berhasil diperbarui.'
            );
    }
}
