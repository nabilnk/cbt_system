<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(
    basePath: dirname(__DIR__)
)
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        $middleware->alias([
            'role' =>
                \App\Http\Middleware\EnsureRole::class,

            'account.active' =>
                \App\Http\Middleware\EnsureActiveAccount::class,

            'school.context' =>
                \App\Http\Middleware\EnsureSchoolContext::class,
            
            'private.no-cache' => 
                \App\Http\Middleware\PreventPrivateResponseCaching::class,
        ]);

        $middleware->redirectGuestsTo(
            function (Request $request): string {
                if ($request->is('admin', 'admin/*', 'guru', 'guru/*')) {
                    return route('staff.login');
                }

                return route('login');
            }
        );

        $middleware->redirectUsersTo(
            fn(Request $request): string =>
                route('dashboard')
        );

    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->create();