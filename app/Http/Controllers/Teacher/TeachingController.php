<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Services\Teachers\TeacherAssignmentService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeachingController extends Controller
{
    public function __construct(
        private readonly TeacherAssignmentService $assignments
    ) {
    }

    public function subjects(Request $request): View
    {
        return $this->render($request, 'subject');
    }

    public function classes(Request $request): View
    {
        return $this->render($request, 'class');
    }

    private function render(
        Request $request,
        string $kind
    ): View {
        $teacher = $request->user();

        $query = $this->assignments
            ->effective($teacher)
            ->with([
                'subject',
                'schoolClass',
                'academicYear',
                'semester',
            ]);

        if ($kind === 'subject') {
            $query
                ->orderBy('subject_id')
                ->orderBy('school_class_id');
        } else {
            $query
                ->orderBy('school_class_id')
                ->orderBy('subject_id');
        }

        return view('teacher.teaching.index', [
            'kind' => $kind,

            'assignments' => $query
                ->orderBy('id')
                ->paginate(10)
                ->withQueryString(),

            'summary' => $this->assignments
                ->summary($teacher),
        ]);
    }
}