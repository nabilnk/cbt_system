<?php

namespace App\Http\Controllers;

use App\Services\Schools\LicenseService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        LicenseService $licenses
    ): View {
        $user = $request->user();

        return view('dashboard.index', [
            'licenseSummary' => $user->isAdmin()
                ? $licenses->summary($user->school)
                : null,
        ]);
    }
}