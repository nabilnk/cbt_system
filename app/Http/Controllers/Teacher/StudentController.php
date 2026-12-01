<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Services\Students\StudentService;
use App\Services\Teachers\TeacherAssignmentService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(
        Request $request,
        StudentService $students,
        TeacherAssignmentService $assignments
    ): View {
        $teacher = $request->user();

        $classIds = $assignments->effective($teacher)
            ->select('school_class_id');

        $records = $students->teacherRoster($teacher)
            ->with([
                'enrollments' => fn ($query) => $query
                    ->where('current_slot', 1)
                    ->whereIn('school_class_id', $classIds)
                    ->with('schoolClass'),
            ])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(10);

        return view('teacher.students.index', [
            'students' => $records,
        ]);
    }
}