<?php

use App\Http\Controllers\Auth\LoginController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Admin\SchoolSettingsController;
use App\Http\Controllers\BrandingLogoController;
use App\Http\Controllers\DashboardController;

use App\Http\Controllers\Admin\AcademicYearController;
use App\Http\Controllers\Admin\SemesterController;

use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Admin\SchoolClassController;

use App\Http\Controllers\Admin\TeacherController;
use App\Http\Controllers\Admin\TeacherAssignmentController;
use App\Http\Controllers\Teacher\TeachingController;

use App\Http\Controllers\Admin\StudentController as AdminStudentController;
use App\Http\Controllers\Admin\StudentImportController;
use App\Http\Controllers\Teacher\StudentController as TeacherStudentController;

use App\Http\Controllers\QuestionBankController;

use App\Http\Controllers\ObjectiveQuestionController;

use App\Http\Controllers\WrittenQuestionController;
use App\Http\Controllers\RichQuestionController;

use App\Http\Controllers\QuestionImportController;

use App\Http\Controllers\QuestionLifecycleController;
use App\Http\Middleware\RequireQuestionRevision;

use App\Http\Controllers\Admin\ExamPeriodController;
use App\Http\Controllers\Admin\ExamPackageController;

use App\Http\Controllers\Admin\ExamConfigurationController;

use App\Http\Controllers\Admin\ExamQuestionController;
use App\Http\Controllers\Admin\ExamPracticeController;

use App\Http\Controllers\Admin\ExamSessionController;

use App\Http\Controllers\Admin\ExamLifecycleController;
use App\Http\Controllers\Student\ExamAdmissionController;

use App\Http\Controllers\Student\ExamAttemptController;
use App\Http\Controllers\Student\StudentRecoveryController;
use App\Http\Controllers\Staff\ExamRecoveryController;

use App\Http\Controllers\Student\PracticeEngineController;
use App\Http\Controllers\Student\MainExamEngineController;

use App\Http\Controllers\Student\StudentExamSecurityController;
use App\Http\Controllers\Staff\ExamSecurityController;

use App\Http\Controllers\Student\ExamSubmissionController;
use App\Http\Controllers\Staff\ExamMonitoringController;

use App\Http\Controllers\Student\StudentExamHeartbeatController;
use App\Http\Controllers\Staff\EssayGradingController;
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

Route::get('/siswa/login', fn () => redirect()->route('login'));

Route::middleware('guest')->group(function () {

    // Admin and Teacher
    Route::get('/staff/login', [
        LoginController::class,
        'showStaff',
    ])->name('staff.login');

    Route::post('/staff/login', [
        LoginController::class,
        'loginStaff',
    ])
        ->middleware('throttle:600,1')
        ->name('staff.login.store');

    // Student
    Route::get('/login', [
        LoginController::class,
        'showStudent',
    ])->name('login');

    Route::post('/login', [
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
    'private.no-cache',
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

            Route::prefix('pemulihan-ujian')->name('exam-recoveries.')->group(function () {
                Route::get('/', [ExamRecoveryController::class, 'index'])->name('index');
                Route::post('/{recovery}/approve', [ExamRecoveryController::class, 'approve'])
                    ->whereNumber('recovery')->name('approve');
                Route::post('/{recovery}/reject', [ExamRecoveryController::class, 'reject'])
                    ->whereNumber('recovery')->name('reject');
            });

            Route::prefix('pengawasan-ujian')->name('exam-security.')->group(function () {
                Route::get('/', [ExamSecurityController::class, 'index'])->name('index');
                Route::get('/{attempt}', [ExamSecurityController::class, 'show'])->whereNumber('attempt')->name('show');
                Route::post('/{attempt}/unblock', [ExamSecurityController::class, 'unblock'])->whereNumber('attempt')->name('unblock');
                Route::post('/{attempt}/block', [ExamSecurityController::class, 'block'])->whereNumber('attempt')->middleware('throttle:20,1,exam-supervisor')->name('block');
                Route::post('/{attempt}/extend', [ExamSecurityController::class, 'extend'])->whereNumber('attempt')->middleware('throttle:20,1,exam-supervisor')->name('extend');
            });

            Route::prefix('monitoring-ujian')->name('exam-monitoring.')->group(function () {
                Route::get('/', [ExamMonitoringController::class, 'index'])->name('index');
                Route::get('/{session}/data', [ExamMonitoringController::class, 'poll'])->whereNumber('session')->middleware('throttle:60,1')->name('poll');
                Route::get('/{session}/peserta/{student}', [ExamMonitoringController::class, 'participant'])->whereNumber(['session', 'student'])->name('participant');
                Route::get('/{session}', [ExamMonitoringController::class, 'show'])->whereNumber('session')->name('show');
            });

            Route::prefix('koreksi-uraian')->name('essay-grading.')->group(function () {
                Route::get('/', [EssayGradingController::class, 'index'])->name('index');
                Route::get('/{attempt}', [EssayGradingController::class, 'show'])->whereNumber('attempt')->name('show');
                Route::get('/{attempt}/soal/{version}/media/{media}', [EssayGradingController::class, 'media'])
                    ->whereNumber(['attempt', 'version', 'media'])->name('media');
                Route::post('/{attempt}/soal/{version}', [EssayGradingController::class, 'store'])
                    ->whereNumber(['attempt', 'version'])->middleware('throttle:60,1,essay-grading')->name('store');
            });

            Route::get('/pengaturan', [
                SchoolSettingsController::class,
                'edit',
            ])->name('settings.edit');

            Route::patch('/pengaturan', [
                SchoolSettingsController::class,
                'update',
            ])->name('settings.update');

            Route::view('/pengaturan-sistem', 'admin.settings-hub')
                ->name('settings.hub');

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

            Route::prefix('mata-pelajaran')
                ->name('subjects.')
                ->group(function () {
                    Route::get('/', [
                        SubjectController::class,
                        'index',
                    ])->name('index');

                    Route::get('/tambah', [
                        SubjectController::class,
                        'create',
                    ])->name('create');

                    Route::post('/', [
                        SubjectController::class,
                        'store',
                    ])->name('store');

                    Route::get('/{subject}/edit', [
                        SubjectController::class,
                        'edit',
                    ])->whereNumber('subject')->name('edit');

                    Route::patch('/{subject}', [
                        SubjectController::class,
                        'update',
                    ])->whereNumber('subject')->name('update');

                    Route::delete('/{subject}', [
                        SubjectController::class,
                        'destroy',
                    ])->whereNumber('subject')->name('destroy');
                });

            Route::prefix('kelas')
                ->name('school-classes.')
                ->group(function () {
                    Route::get('/', [
                        SchoolClassController::class,
                        'index',
                    ])->name('index');

                    Route::get('/tambah', [
                        SchoolClassController::class,
                        'create',
                    ])->name('create');

                    Route::post('/', [
                        SchoolClassController::class,
                        'store',
                    ])->name('store');

                    Route::get('/{schoolClass}/edit', [
                        SchoolClassController::class,
                        'edit',
                    ])->whereNumber('schoolClass')->name('edit');

                    Route::patch('/{schoolClass}', [
                        SchoolClassController::class,
                        'update',
                    ])->whereNumber('schoolClass')->name('update');

                    Route::delete('/{schoolClass}', [
                        SchoolClassController::class,
                        'destroy',
                    ])->whereNumber('schoolClass')->name('destroy');
                });

            Route::prefix('guru')
                ->name('teachers.')
                ->group(function () {
                    Route::get('/', [
                        TeacherController::class,
                        'index',
                    ])->name('index');

                    Route::get('/tambah', [
                        TeacherController::class,
                        'create',
                    ])->name('create');

                    Route::post('/', [
                        TeacherController::class,
                        'store',
                    ])->name('store');

                    Route::get('/{teacher}/edit', [
                        TeacherController::class,
                        'edit',
                    ])->whereNumber('teacher')->name('edit');

                    Route::patch('/{teacher}', [
                        TeacherController::class,
                        'update',
                    ])->whereNumber('teacher')->name('update');

                    Route::patch('/{teacher}/password', [
                        TeacherController::class,
                        'resetPassword',
                    ])->whereNumber('teacher')->name('password');

                    Route::post('/{teacher}/penugasan', [
                        TeacherAssignmentController::class,
                        'store',
                    ])->whereNumber('teacher')
                        ->name('assignments.store');

                    Route::post('/{teacher}/penugasan-independen', [TeacherAssignmentController::class, 'independent'])
                        ->whereNumber('teacher')->name('assignments.independent');

                    Route::patch(
                        '/{teacher}/penugasan/{assignment}/status',
                        [
                            TeacherAssignmentController::class,
                            'updateStatus',
                        ]
                    )->whereNumber('teacher')
                        ->whereNumber('assignment')
                        ->name('assignments.status');
                });

            Route::prefix('siswa')
                ->name('students.')
                ->group(function () {
                    Route::get('/', [
                        AdminStudentController::class,
                        'index',
                    ])->name('index');

                    Route::get('/tambah', [
                        AdminStudentController::class,
                        'create',
                    ])->name('create');

                    Route::post('/', [
                        AdminStudentController::class,
                        'store',
                    ])->name('store');

                    Route::get('/import', [
                        StudentImportController::class,
                        'index',
                    ])->name('import.index');

                    Route::get('/import/template', [
                        StudentImportController::class,
                        'template',
                    ])->name('import.template');

                    Route::post('/import/preview', [
                        StudentImportController::class,
                        'preview',
                    ])->middleware('throttle:10,1')
                        ->name('import.preview');

                    Route::post('/import/commit', [
                        StudentImportController::class,
                        'commit',
                    ])->middleware('throttle:5,1')
                        ->name('import.commit');

                    Route::get('/{student}/edit', [
                        AdminStudentController::class,
                        'edit',
                    ])->whereNumber('student')->name('edit');

                    Route::patch('/{student}', [
                        AdminStudentController::class,
                        'update',
                    ])->whereNumber('student')->name('update');

                    Route::patch('/{student}/password', [
                        AdminStudentController::class,
                        'resetPassword',
                    ])->whereNumber('student')->name('password');

                    Route::post('/{student}/enrollment', [
                        AdminStudentController::class,
                        'enrollment',
                    ])->whereNumber('student')->name('enrollment');
                });

            Route::prefix('bank-soal')
                ->name('questions.')
                ->middleware(RequireQuestionRevision::class)
                ->group(function () {

                    Route::get('/', [
                        QuestionBankController::class,
                        'index',
                    ])->name('index');

                    Route::get('/tambah', [
                        QuestionBankController::class,
                        'create',
                    ])->name('create');

                    Route::post('/', [
                        QuestionBankController::class,
                        'store',
                    ])->name('store');

                    Route::get('/{question}/edit', [
                        QuestionBankController::class,
                        'edit',
                    ])->whereNumber('question')->name('edit');

                    Route::patch('/{question}', [
                        QuestionBankController::class,
                        'update',
                    ])->whereNumber('question')->name('update');

                    Route::patch('/{question}/objective', [
                        ObjectiveQuestionController::class,
                        'update',
                    ])->whereNumber('question')->name('objective.update');

                    Route::patch('/{question}/written', [
                        WrittenQuestionController::class,
                        'update',
                    ])->whereNumber('question')->name('written.update');

                    Route::get('/{question}/rich', [RichQuestionController::class, 'edit'])
                        ->whereNumber('question')->name('rich.edit');
                    Route::patch('/{question}/rich', [RichQuestionController::class, 'update'])
                        ->whereNumber('question')->name('rich.update');
                    Route::post('/{question}/media', [RichQuestionController::class, 'storeMedia'])
                        ->whereNumber('question')->middleware('throttle:10,1')->name('media.store');
                    Route::get('/{question}/media/{media}', [RichQuestionController::class, 'showMedia'])
                        ->whereNumber('question')->whereNumber('media')->name('media.show');
                    Route::post('/{question}/stimuli', [RichQuestionController::class, 'storeStimulus'])
                        ->whereNumber('question')->name('stimuli.store');
                    Route::patch('/{question}/stimulus', [RichQuestionController::class, 'updateStimulus'])
                        ->whereNumber('question')->name('stimulus.update');

                    Route::get('/import', [QuestionImportController::class, 'index'])->name('import.index');
                    Route::get('/import/template/{format}', [QuestionImportController::class, 'template'])
                        ->where('format', 'xlsx|docx')->name('import.template');
                    Route::post('/import/preview', [QuestionImportController::class, 'preview'])
                        ->middleware('throttle:10,1')->name('import.preview');
                    Route::post('/import/commit', [QuestionImportController::class, 'commit'])
                        ->middleware('throttle:5,1')->name('import.commit');

                    Route::post('/{question}/publish', [QuestionLifecycleController::class, 'publish'])->whereNumber('question')->name('publish');
                    Route::post('/{question}/revise', [QuestionLifecycleController::class, 'revise'])->whereNumber('question')->name('revise');
                    Route::get('/{question}/versions', [QuestionLifecycleController::class, 'index'])->whereNumber('question')->name('versions.index');
                    Route::get('/{question}/versions/{version}', [QuestionLifecycleController::class, 'show'])->whereNumber('question')->whereNumber('version')->name('versions.show');
                    Route::get('/{question}/versions/{version}/media/{media}', [QuestionLifecycleController::class, 'media'])->whereNumber('question')->whereNumber('version')->whereNumber('media')->name('versions.media');

                });

            Route::prefix('periode-ujian')->name('exam-periods.')->group(function () {
                Route::get('/', [ExamPeriodController::class, 'index'])->name('index');
                Route::get('/tambah', [ExamPeriodController::class, 'create'])->name('create');
                Route::post('/', [ExamPeriodController::class, 'store'])->name('store');
                Route::get('/{period}/edit', [ExamPeriodController::class, 'edit'])->whereNumber('period')->name('edit');
                Route::patch('/{period}', [ExamPeriodController::class, 'update'])->whereNumber('period')->name('update');
                Route::patch('/{period}/archive', [ExamPeriodController::class, 'archive'])->whereNumber('period')->name('archive');
            });

            Route::prefix('paket-ujian')->name('exam-packages.')->group(function () {
                Route::get('/', [ExamPackageController::class, 'index'])->name('index');
                Route::get('/tambah', [ExamPackageController::class, 'create'])->name('create');
                Route::post('/', [ExamPackageController::class, 'store'])->name('store');
                Route::get('/{package}/edit', [ExamPackageController::class, 'edit'])->whereNumber('package')->name('edit');
                Route::patch('/{package}', [ExamPackageController::class, 'update'])->whereNumber('package')->name('update');
                Route::get('/{package}/configuration', [ExamConfigurationController::class, 'edit'])
                    ->whereNumber('package')->name('configuration.edit');
                Route::patch('/{package}/configuration', [ExamConfigurationController::class, 'update'])
                    ->whereNumber('package')->name('configuration.update');

                Route::get('/{package}/questions', [ExamQuestionController::class, 'edit'])
                    ->whereNumber('package')->name('questions.edit');
                Route::get('/{package}/questions/catalog', [ExamQuestionController::class, 'catalog'])
                    ->whereNumber('package')->name('questions.catalog');
                Route::patch('/{package}/questions', [ExamQuestionController::class, 'update'])
                    ->whereNumber('package')->name('questions.update');

                Route::get('/{package}/practice', [ExamPracticeController::class, 'edit'])
                    ->whereNumber('package')->name('practice.edit');
                Route::get('/{package}/practice/catalog', [ExamPracticeController::class, 'catalog'])
                    ->whereNumber('package')->name('practice.catalog');
                Route::patch('/{package}/practice', [ExamPracticeController::class, 'update'])
                    ->whereNumber('package')->name('practice.update');

                Route::post('/{package}/publish', [ExamLifecycleController::class, 'publish'])->whereNumber('package')->name('publish');
                Route::post('/{package}/revise', [ExamLifecycleController::class, 'revise'])->whereNumber('package')->name('revise');
                Route::get('/{package}/versions', [ExamLifecycleController::class, 'index'])->whereNumber('package')->name('versions.index');
                Route::get('/{package}/versions/{version}', [ExamLifecycleController::class, 'show'])->whereNumber('package')->whereNumber('version')->name('versions.show');
            });

            Route::get('/kartu-peserta', [\App\Http\Controllers\PeriodParticipantCardController::class, 'index'])->name('exam-cards.index');
            Route::get('/kartu-peserta/{period}/cetak', [\App\Http\Controllers\PeriodParticipantCardController::class, 'print'])->whereNumber('period')->middleware('throttle:10,1')->name('exam-cards.print');

            Route::prefix('sesi-ujian')->name('exam-sessions.')->group(function () {
                Route::get('/', [ExamSessionController::class, 'index'])->name('index');
                Route::get('/{session}/cards', \App\Http\Controllers\Admin\ExamParticipantCardController::class)
                    ->whereNumber('session')->middleware('throttle:10,1')->name('cards');
                Route::get('/tambah', [ExamSessionController::class, 'create'])->name('create');
                Route::post('/', [ExamSessionController::class, 'store'])->name('store');
                Route::get('/{session}/edit', [ExamSessionController::class, 'edit'])->whereNumber('session')->name('edit');
                Route::patch('/{session}', [ExamSessionController::class, 'update'])->whereNumber('session')->name('update');
                Route::patch('/{session}/cancel', [ExamSessionController::class, 'cancel'])->whereNumber('session')->name('cancel');
                Route::post('/{session}/token', [ExamSessionController::class, 'issueToken'])->whereNumber('session')
                    ->middleware('throttle:10,1')->name('token');
                Route::post('/{session}/token/lihat', [ExamSessionController::class, 'revealToken'])->whereNumber('session')
                    ->middleware('throttle:10,1,exam-token-reveal')->name('token.reveal');
                Route::post('/{session}/schedule', [ExamSessionController::class, 'schedule'])->whereNumber('session')->name('schedule');
                Route::post('/{session}/peserta', [ExamSessionController::class, 'enroll'])->whereNumber('session')->name('enroll');
                Route::patch('/{session}/peserta/{student}', [ExamSessionController::class, 'removeParticipant'])
                    ->whereNumber(['session','student'])->name('participants.remove');
            });

        });

    // Teacher Portal
    Route::prefix('guru')
        ->name('teacher.')
        ->middleware('role:teacher')
        ->group(function () {

            Route::get('/dashboard', DashboardController::class)
                ->name('dashboard');

            Route::prefix('pemulihan-ujian')->name('exam-recoveries.')->group(function () {
                Route::get('/', [ExamRecoveryController::class, 'index'])->name('index');
                Route::post('/{recovery}/approve', [ExamRecoveryController::class, 'approve'])
                    ->whereNumber('recovery')->name('approve');
                Route::post('/{recovery}/reject', [ExamRecoveryController::class, 'reject'])
                    ->whereNumber('recovery')->name('reject');
            });

            Route::prefix('pengawasan-ujian')->name('exam-security.')->group(function () {
                Route::get('/', [ExamSecurityController::class, 'index'])->name('index');
                Route::get('/{attempt}', [ExamSecurityController::class, 'show'])->whereNumber('attempt')->name('show');
                Route::post('/{attempt}/unblock', [ExamSecurityController::class, 'unblock'])->whereNumber('attempt')->name('unblock');
                Route::post('/{attempt}/block', [ExamSecurityController::class, 'block'])->whereNumber('attempt')->middleware('throttle:20,1,exam-supervisor')->name('block');
                Route::post('/{attempt}/extend', [ExamSecurityController::class, 'extend'])->whereNumber('attempt')->middleware('throttle:20,1,exam-supervisor')->name('extend');
            });

            Route::prefix('monitoring-ujian')->name('exam-monitoring.')->group(function () {
                Route::get('/', [ExamMonitoringController::class, 'index'])->name('index');
                Route::get('/{session}/data', [ExamMonitoringController::class, 'poll'])->whereNumber('session')->middleware('throttle:60,1')->name('poll');
                Route::get('/{session}/peserta/{student}', [ExamMonitoringController::class, 'participant'])->whereNumber(['session', 'student'])->name('participant');
                Route::get('/{session}', [ExamMonitoringController::class, 'show'])->whereNumber('session')->name('show');
            });

            Route::prefix('koreksi-uraian')->name('essay-grading.')->group(function () {
                Route::get('/', [EssayGradingController::class, 'index'])->name('index');
                Route::get('/{attempt}', [EssayGradingController::class, 'show'])->whereNumber('attempt')->name('show');
                Route::get('/{attempt}/soal/{version}/media/{media}', [EssayGradingController::class, 'media'])
                    ->whereNumber(['attempt', 'version', 'media'])->name('media');
                Route::post('/{attempt}/soal/{version}', [EssayGradingController::class, 'store'])
                    ->whereNumber(['attempt', 'version'])->middleware('throttle:60,1,essay-grading')->name('store');
            });

            Route::get('/mata-pelajaran', [
                TeachingController::class,
                'subjects',
            ])->name('subjects.index');

            Route::get('/kelas', [
                TeachingController::class,
                'classes',
            ])->name('school-classes.index');

            Route::get('/siswa', [
                TeacherStudentController::class,
                'index',
            ])->name('students.index');

            Route::prefix('bank-soal')
                ->name('questions.')
                ->middleware(RequireQuestionRevision::class)
                ->group(function () {

                    Route::get('/', [
                        QuestionBankController::class,
                        'index',
                    ])->name('index');

                    Route::get('/tambah', [
                        QuestionBankController::class,
                        'create',
                    ])->name('create');

                    Route::post('/', [
                        QuestionBankController::class,
                        'store',
                    ])->name('store');

                    Route::get('/{question}/edit', [
                        QuestionBankController::class,
                        'edit',
                    ])->whereNumber('question')->name('edit');

                    Route::patch('/{question}', [
                        QuestionBankController::class,
                        'update',
                    ])->whereNumber('question')->name('update');

                    Route::patch('/{question}/objective', [
                        ObjectiveQuestionController::class,
                        'update',
                    ])->whereNumber('question')->name('objective.update');

                    Route::patch('/{question}/written', [
                        WrittenQuestionController::class,
                        'update',
                    ])->whereNumber('question')->name('written.update');

                    Route::get('/{question}/rich', [RichQuestionController::class, 'edit'])
                        ->whereNumber('question')->name('rich.edit');
                    Route::patch('/{question}/rich', [RichQuestionController::class, 'update'])
                        ->whereNumber('question')->name('rich.update');
                    Route::post('/{question}/media', [RichQuestionController::class, 'storeMedia'])
                        ->whereNumber('question')->middleware('throttle:10,1')->name('media.store');
                    Route::get('/{question}/media/{media}', [RichQuestionController::class, 'showMedia'])
                        ->whereNumber('question')->whereNumber('media')->name('media.show');
                    Route::post('/{question}/stimuli', [RichQuestionController::class, 'storeStimulus'])
                        ->whereNumber('question')->name('stimuli.store');
                    Route::patch('/{question}/stimulus', [RichQuestionController::class, 'updateStimulus'])
                        ->whereNumber('question')->name('stimulus.update');

                    Route::get('/import', [QuestionImportController::class, 'index'])->name('import.index');
                    Route::get('/import/template/{format}', [QuestionImportController::class, 'template'])
                        ->where('format', 'xlsx|docx')->name('import.template');
                    Route::post('/import/preview', [QuestionImportController::class, 'preview'])
                        ->middleware('throttle:10,1')->name('import.preview');
                    Route::post('/import/commit', [QuestionImportController::class, 'commit'])
                        ->middleware('throttle:5,1')->name('import.commit');

                    Route::post('/{question}/publish', [QuestionLifecycleController::class, 'publish'])->whereNumber('question')->name('publish');
                    Route::post('/{question}/revise', [QuestionLifecycleController::class, 'revise'])->whereNumber('question')->name('revise');
                    Route::get('/{question}/versions', [QuestionLifecycleController::class, 'index'])->whereNumber('question')->name('versions.index');
                    Route::get('/{question}/versions/{version}', [QuestionLifecycleController::class, 'show'])->whereNumber('question')->whereNumber('version')->name('versions.show');
                    Route::get('/{question}/versions/{version}/media/{media}', [QuestionLifecycleController::class, 'media'])->whereNumber('question')->whereNumber('version')->whereNumber('media')->name('versions.media');
                });

        });

    // Student Portal
    Route::prefix('siswa')
        ->name('student.')
        ->middleware('role:student')
        ->group(function () {

            Route::get('/dashboard', [ExamAdmissionController::class, 'index'])
                ->name('dashboard');
            Route::get('/kartu-peserta', [\App\Http\Controllers\PeriodParticipantCardController::class, 'index'])->name('exam-cards.index');
            Route::get('/kartu-peserta/{period}/cetak', [\App\Http\Controllers\PeriodParticipantCardController::class, 'print'])->whereNumber('period')->middleware('throttle:10,1')->name('exam-cards.print');

            Route::prefix('sesi-ujian')->name('exam-sessions.')->group(function () {
                Route::get('/', [ExamAdmissionController::class, 'index'])->name('index');
                Route::get('/{session}', [ExamAdmissionController::class, 'show'])
                    ->whereNumber('session')->name('show');
                Route::post('/{session}/admission', [ExamAdmissionController::class, 'admit'])
                    ->whereNumber('session')->middleware('throttle:5,1,cbt-student-admission:')->name('admit');
                Route::get('/{session}/persiapan', [ExamAdmissionController::class, 'preparation'])
                    ->whereNumber('session')->name('preparation');
                Route::post('/{session}/attempt', [ExamAttemptController::class, 'prepare'])
                    ->whereNumber('session')->name('attempt.prepare');
                Route::get('/{session}/latihan', [PracticeEngineController::class, 'show'])
                    ->whereNumber('session')->name('practice');
                Route::post('/{session}/latihan/mulai', [PracticeEngineController::class, 'start'])
                    ->whereNumber('session')->name('practice.start');
                Route::post('/{session}/latihan/soal/{question}/jawaban', [PracticeEngineController::class, 'answer'])
                    ->whereNumber(['session', 'question'])->name('practice.answer');
                Route::post('/{session}/latihan/selesai', [PracticeEngineController::class, 'finish'])
                    ->whereNumber('session')->name('practice.finish');
                Route::get('/{session}/latihan/soal/{question}/media/{media}', [PracticeEngineController::class, 'media'])
                    ->whereNumber(['session', 'question', 'media'])->name('practice.media');
                Route::post('/{session}/ujian/mulai', [MainExamEngineController::class, 'start'])
                    ->whereNumber('session')->name('main.start');
                Route::post('/{session}/ujian/soal/{position}/jawaban', [MainExamEngineController::class, 'answer'])
                    ->whereNumber(['session', 'position'])->name('main.answer');
                Route::post('/{session}/ujian/soal/{position}/sinkronisasi', [MainExamEngineController::class, 'sync'])
                    ->whereNumber(['session', 'position'])->name('main.sync');
                Route::get('/{session}/ujian/soal/{question}/media/{media}', [MainExamEngineController::class, 'media'])
                    ->whereNumber(['session', 'question', 'media'])->name('main.media');
                Route::post('/{session}/ujian/pengawasan/laporan', [StudentExamSecurityController::class, 'report'])
                    ->whereNumber('session')->middleware('throttle:60,1')->name('main.security.report');
                Route::post('/{session}/heartbeat', [StudentExamHeartbeatController::class, 'beat'])->whereNumber('session')->middleware('throttle:12,1,exam-heartbeat')->name('heartbeat');
                Route::post('/{session}/ujian/kumpulkan', [ExamSubmissionController::class, 'submit'])
                    ->whereNumber('session')->middleware('throttle:20,1')->name('main.submit');
                Route::get('/{session}/penyelesaian', [ExamSubmissionController::class, 'completion'])
                    ->whereNumber('session')->name('completion');
                Route::get('/{session}/ujian/{position?}', [MainExamEngineController::class, 'show'])
                    ->whereNumber(['session', 'position'])->name('main');
                Route::get('/{session}/ujian/konten/{position?}', [MainExamEngineController::class, 'fragment'])
                    ->whereNumber(['session', 'position'])->name('main.fragment');
                Route::get('/{session}/attempt', [ExamAttemptController::class, 'show'])
                    ->whereNumber('session')->name('attempt');
                Route::get('/{session}/pemulihan', [StudentRecoveryController::class, 'show'])
                    ->whereNumber('session')->name('recovery');
                Route::post('/{session}/pemulihan', [StudentRecoveryController::class, 'store'])
                    ->whereNumber('session')->middleware('throttle:5,1,cbt-student-recovery:')->name('recovery.store');
            });
        });
});

\Illuminate\Support\Facades\Route::middleware(['auth', 'school.context', 'account.active', 'private.no-cache'])->group(function () {
    \Illuminate\Support\Facades\Route::middleware('role:admin')->group(function () {
        \Illuminate\Support\Facades\Route::get('/admin/result-publication', [\App\Http\Controllers\ResultPublicationController::class, 'form'])->name('results.publication.form');
        \Illuminate\Support\Facades\Route::post('/admin/result-publication/preview', [\App\Http\Controllers\ResultPublicationController::class, 'preview'])->name('results.publication.preview');
        \Illuminate\Support\Facades\Route::post('/admin/result-publication/publish', [\App\Http\Controllers\ResultPublicationController::class, 'publish'])->name('results.publication.publish');
        \Illuminate\Support\Facades\Route::post('/admin/result-publication/recalculate', [\App\Http\Controllers\ResultPublicationController::class, 'recalculate'])->name('results.publication.recalculate');
        \Illuminate\Support\Facades\Route::post('/admin/result-publication/history', [\App\Http\Controllers\ResultPublicationController::class, 'history'])->name('results.publication.history');
        \Illuminate\Support\Facades\Route::post('/admin/result-publication/close', [\App\Http\Controllers\ResultPublicationController::class, 'close'])->name('results.publication.close');
        \Illuminate\Support\Facades\Route::get('/admin/result-report', [\App\Http\Controllers\ExamResultReportController::class, '__invoke'])->name('results.report');
        \Illuminate\Support\Facades\Route::get('/admin/answer-analysis', [\App\Http\Controllers\AnswerAnalysisReportController::class, '__invoke'])->name('results.analysis');
        \Illuminate\Support\Facades\Route::get('/admin/result-report/excel', [\App\Http\Controllers\ReportExcelExportController::class, 'results'])->middleware('throttle:10,1')->name('results.report.excel');
        \Illuminate\Support\Facades\Route::get('/admin/answer-analysis/excel', [\App\Http\Controllers\ReportExcelExportController::class, 'analysis'])->middleware('throttle:10,1')->name('results.analysis.excel');
    });
    \Illuminate\Support\Facades\Route::middleware('role:student')->group(function () {
        \Illuminate\Support\Facades\Route::get('/siswa/hasil-ujian', \App\Http\Controllers\Student\StudentResultIndexController::class)->name('results.student.index');
        \Illuminate\Support\Facades\Route::get('/student/results/{attempt}', [\App\Http\Controllers\ResultPublicationController::class, 'student'])->whereNumber('attempt')->name('results.student.show');
    });
});
