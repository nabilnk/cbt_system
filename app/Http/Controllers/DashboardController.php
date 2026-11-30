<?php

namespace App\Http\Controllers;

use App\Services\Academic\AcademicCalendarService;
use App\Services\Schools\LicenseService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        LicenseService $licenses,
        AcademicCalendarService $calendar
    ): View {
        $user = $request->user();
        $school = $user->school;

        return view('dashboard.index', [
            'licenseSummary' => $user->isAdmin()
                ? $licenses->summary($school)
                : null,

            'academicCalendar' => $calendar->current($school),
        ]);
    }
}