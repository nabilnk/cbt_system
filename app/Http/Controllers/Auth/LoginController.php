<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\StaffLoginRequest;
use App\Http\Requests\Auth\StudentLoginRequest;
use App\Services\Auth\PortalAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function __construct(
        private readonly PortalAuthentication $authentication
    ) {}

    public function showStaff(): View
    {
        return view('auth.login', [
            'portal' => 'staff',
            'school' => $this->authentication->school(),
        ]);
    }

    public function showStudent(): View
    {
        return view('auth.login', [
            'portal' => 'student',
            'school' => $this->authentication->school(),
        ]);
    }

    public function loginStaff(
        StaffLoginRequest $request
    ): RedirectResponse {
        $user = $this->authentication->authenticate(
            request: $request,

            field: 'email',

            identifier: $request->validated('email'),

            password: $request->validated('password'),

            roles: [
                UserRole::Admin->value,
                UserRole::Teacher->value,
            ],

            remember: $request->boolean('remember')
        );

        return redirect()->route(
            $user->role->dashboardRoute()
        );
    }

    public function loginStudent(
        StudentLoginRequest $request
    ): RedirectResponse {
        $byNumber = $request->validated('identity_type') === 'participant_number';
        $field = $byNumber ? 'participant_number' : 'nisn';
        $user = $this->authentication->authenticate(
            request: $request,

            field: $field,

            identifier: strtoupper($request->validated($field)),

            password: $request->validated('password'),

            roles: [
                UserRole::Student->value,
            ],

            remember: false
        );

        return redirect()->route(
            $user->role->dashboardRoute()
        );
    }

    public function logout(
        Request $request
    ): RedirectResponse {
        $loginRoute = $request->user()
            ->role
            ->loginRoute();

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()
            ->route($loginRoute)
            ->with(
                'status',
                'Anda berhasil keluar dari aplikasi.'
            );
    }
}
