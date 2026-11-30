<?php

use App\Http\Controllers\Auth\LoginController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Admin\SchoolSettingsController;
use App\Http\Controllers\BrandingLogoController;
use App\Http\Controllers\DashboardController;

use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\SemesterController;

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

            Route::prefix('tahun-ajaran')
                ->name('academic-years.')
                ->group(function () {
                    Route::get('/', [
                        AcademicYearController::class,
                        'index'
                    ])->name('index');

                    Route::get('/tambah', [
                        AcademicYearController::class,
                        'create'
                    ])->name('create');

                    Route::post('/', [
                        AcademicYearController::class,
                        'store'
                    ])->name('store');

                    Route::get('/{year}/edit', [
                        AcademicYearController::class,
                        'edit'
                    ])->whereNumber('year')->name('edit');

                    Route::patch('/{year}', [
                        AcademicYearController::class,
                        'update'
                    ])->whereNumber('year')->name('update');

                    Route::patch('/{year}/aktifkan', [
                        AcademicYearController::class,
                        'activate'
                    ])->whereNumber('year')->name('activate');

                    Route::delete('/{year}', [
                        AcademicYearController::class,
                        'destroy'
                    ])->whereNumber('year')->name('destroy');

                    Route::prefix('{year}/semester')
                        ->name('semesters.')
                        ->where(['year' => '[0-9]+'])
                        ->group(function () {
                            Route::get('/tambah', [
                                SemesterController::class,
                                'create'
                            ])->name('create');

                            Route::post('/', [
                                SemesterController::class,
                                'store'
                            ])->name('store');

                            Route::get('/{semester}/edit', [
                                SemesterController::class,
                                'edit'
                            ])->whereNumber('semester')->name('edit');

                            Route::patch('/{semester}', [
                                SemesterController::class,
                                'update'
                            ])->whereNumber('semester')->name('update');

                            Route::patch('/{semester}/aktifkan', [
                                SemesterController::class,
                                'activate'
                            ])->whereNumber('semester')->name('activate');

                            Route::delete('/{semester}', [
                                SemesterController::class,
                                'destroy'
                            ])->whereNumber('semester')->name('destroy');
                        });
                });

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