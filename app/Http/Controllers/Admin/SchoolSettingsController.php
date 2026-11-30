<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSchoolSettingsRequest;
use App\Services\Schools\LicenseService;
use App\Services\Schools\SchoolBrandingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SchoolSettingsController extends Controller
{
    public function edit(
        Request $request,
        LicenseService $licenses
    ): View {
        $school = $request->user()->school;

        Gate::authorize('update', $school);

        return view('admin.settings.edit', [
            'school' => $school,
            'licenseSummary' => $licenses->summary($school),
        ]);
    }

    public function update(
        UpdateSchoolSettingsRequest $request,
        SchoolBrandingService $branding
    ): RedirectResponse {
        $data = $request->validated();

        $branding->update(
            school: $request->user()->school,
            name: $data['name'],
            appName: $data['app_name'],
            logo: $request->file('logo'),
            removeLogo: $request->boolean('remove_logo')
        );

        return redirect()
            ->route('admin.settings.edit')
            ->with(
                'success',
                'Pengaturan sekolah berhasil diperbarui.'
            );
    }
}