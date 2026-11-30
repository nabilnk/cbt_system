<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSchoolContext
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

        $schoolCode = config('cbt.school_code');

        abort_unless(
            is_string($schoolCode)
                && $schoolCode !== '',
            503,
            'Konfigurasi sekolah belum tersedia.'
        );

        if ($user->school?->code === $schoolCode) {
            return $next($request);
        }

        $loginRoute = $user->role->loginRoute();

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if ($request->expectsJson()) {
            abort(403, 'Akses sekolah tidak diizinkan.');
        }

        return redirect()
            ->route($loginRoute)
            ->withErrors([
                'auth' => 'Akses sekolah tidak diizinkan. '
                    .'Silakan masuk kembali.',
            ]);
    }
}