<?php

use App\Http\Controllers\Auth\LoginController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Admin\SchoolSettingsController;
use App\Http\Controllers\BrandingLogoController;
use App\Http\Controllers\DashboardController;

/*
|--------------------------------------------------------------------------
| Entry Point
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return redirect()->route('login');
})->name('home');

Route::get('/branding/logo', BrandingLogoController::class)
    ->name('branding.logo');

/*
|--------------------------------------------------------------------------
| Guest Authentication Routes
|--------------------------------------------------------------------------
*/

Route::middleware('guest')->group(function () {

    // Admin and Teacher
    Route::get('/login', [
        LoginController::class,
        'showStaff',
    ])->name('login');

    Route::post('/login', [
        LoginController::class,
        'loginStaff',
    ])
        ->middleware('throttle:600,1')
        ->name('staff.login.store');

    // Student
    Route::get('/siswa/login', [
        LoginController::class,
        'showStudent',
    ])->name('student.login');

    Route::post('/siswa/login', [
        LoginController::class,
        'loginStudent',
    ])
        ->middleware('throttle:600,1')
        ->name('student.login.store');
});

/*
|--------------------------------------------------------------------------
| Logout
|--------------------------------------------------------------------------
*/

Route::post('/logout', [
    LoginController::class,
    'logout',
])
    ->middleware('auth')
    ->name('logout');

/*
|--------------------------------------------------------------------------
| Protected Routes
|--------------------------------------------------------------------------
*/

Route::middleware([
    'auth',
    'school.context',
    'account.active',
])->group(function () {

    Route::get('/dashboard', function (Request $request) {
        return redirect()->route(
            $request->user()->role->dashboardRoute()
        );
    })->name('dashboard');

    // Admin Portal
    Route::prefix('admin')
        ->name('admin.')
        ->middleware('role:admin')
        ->group(function () {

            Route::get('/dashboard', DashboardController::class)
                ->name('dashboard');

            Route::get('/pengaturan', [
                SchoolSettingsController::class,
                'edit',
            ])->name('settings.edit');

            Route::patch('/pengaturan', [
                SchoolSettingsController::class,
                'update',
            ])->name('settings.update');

        });

    // Teacher Portal
    Route::prefix('guru')
        ->name('teacher.')
        ->middleware('role:teacher')
        ->group(function () {

            Route::get('/dashboard', DashboardController::class)
                ->name('dashboard');
        });

    // Student Portal
    Route::prefix('siswa')
        ->name('student.')
        ->middleware('role:student')
        ->group(function () {

            Route::get('/dashboard', DashboardController::class)
                ->name('dashboard');
        });
});