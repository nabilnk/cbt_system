<?php

namespace App\Http\Controllers;

use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use App\Services\Schools\LicenseService;
use App\Services\Students\StudentService;
use App\Services\Teachers\TeacherAssignmentService;
use App\Services\Teachers\TeacherService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        LicenseService $licenses,
        AcademicCalendarService $calendar,
        MasterCatalogService $catalog,
        TeacherService $teachers,
        TeacherAssignmentService $assignments,
        StudentService $students
    ): View {
        $user = $request->user();
        $school = $user->school;

        $current = $calendar->current($school);

        return view('dashboard.index', [
            'licenseSummary' => $user->isAdmin()
                ? $licenses->summary($school)
                : null,

            'academicCalendar' => $current,

            'masterSummary' => $user->isAdmin()
                ? $catalog->summary(
                    $school,
                    $current['year']?->id
                )
                : null,

            'teacherSummary' => $user->isAdmin()
                ? $teachers->summary($school)
                : null,

            'teachingSummary' => $user->isTeacher()
                ? $assignments->summary($user)
                : null,

            'studentSummary' => $user->isAdmin()
                ? $students->summary($school)
                : null,

            'rosterCount' => $user->isTeacher()
                ? $students->teacherRoster($user)->count()
                : null,

            'studentEnrollment' => $user->isStudent()
                ? $students->currentEnrollment($user)
                : null,
        ]);
    }
}