<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {
        $user = $request->user();

        abort_unless(
            $user instanceof User
                && $user->canAccessSchool(),
            403,
            'Akun atau sekolah Anda sedang tidak aktif.'
        );

        return $next($request);
    }
}