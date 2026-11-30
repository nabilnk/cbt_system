<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $user = $request->user();

        abort_unless(
            $user instanceof User,
            403
        );

        if ($user->canAccessSchool()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(
                403,
                'Akun atau sekolah Anda sedang tidak aktif.'
            );
        }

        $loginRoute = $user->role->loginRoute();

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()
            ->route($loginRoute)
            ->withErrors([
                'auth' => 'Akun atau sekolah Anda sedang tidak aktif. '
                    .'Silakan hubungi administrator.',
            ]);
    }
}