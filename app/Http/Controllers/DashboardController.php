<?php

namespace App\Http\Controllers;

use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use App\Services\Schools\LicenseService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        LicenseService $licenses,
        AcademicCalendarService $calendar,
        MasterCatalogService $catalog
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
        ]);
    }
}