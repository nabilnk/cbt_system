<?php

use App\Models\School;
use App\Services\Academic\AcademicCalendarService;
use App\Services\Academic\MasterCatalogService;
use App\Services\Students\StudentService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;

if (
    PHP_SAPI !== 'cli'
    || ! in_array('--env=testing', $argv, true)
) {
    exit("STOP: --env=testing is required.\n");
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';

$app->make(Kernel::class)->bootstrap();

function guardTestingDatabase(): void
{
    if (! app()->environment('testing')) {
        throw new RuntimeException(
            'Unsafe application environment.'
        );
    }

    $connection = DB::connection();

    if (
        $connection->getDriverName() !== 'mysql'
        || $connection->getDatabaseName()
            !== 'db_cbt_system_testing'
        || $connection->getConfig('username') !== 'cbt_test'
        || ! in_array(
            $connection->getConfig('host'),
            ['127.0.0.1', 'localhost'],
            true
        )
    ) {
        throw new RuntimeException(
            'Unsafe testing database configuration.'
        );
    }

    $identity = DB::selectOne(
        'SELECT DATABASE() AS db, CURRENT_USER() AS account'
    );

    if (
        $identity->db !== 'db_cbt_system_testing'
        || ! str_starts_with(
            $identity->account,
            'cbt_test@'
        )
    ) {
        throw new RuntimeException(
            'Unexpected MySQL database identity.'
        );
    }
}

function runWorker(
    int $schoolId,
    int $classId,
    string $nisn
): void {
    $school = School::query()->findOrFail($schoolId);

    echo "READY\n";
    flush();

    try {
        app(StudentService::class)->create(
            $school,
            [
                'nisn' => $nisn,
                'name' => 'Concurrency Test Student',
                'gender' => 'L',
                'school_class_id' => $classId,
                'password' => 'ConcurrencyTest123!',
                'is_active' => true,
            ]
        );

        echo "RESULT:created\n";
    } catch (ValidationException $exception) {
        if (isset($exception->errors()['quota'])) {
            echo "RESULT:quota_rejected\n";

            return;
        }

        throw $exception;
    }
}

function runProbe(): void
{
    foreach ([
        'schools',
        'users',
        'academic_years',
        'school_classes',
        'student_enrollments',
    ] as $table) {
        if (! Schema::hasTable($table)) {
            throw new RuntimeException(
                'Testing schema is not ready: '.$table
            );
        }
    }

    $school = null;
    $processes = [];
    $passed = false;

    try {
        $school = School::factory()->create();

        $school->license()->create([
            'expires_on' => now()->addYear()->toDateString(),
            'student_limit' => 1,
        ]);

        $calendar = app(AcademicCalendarService::class);

        $year = $calendar->saveYear(
            $school,
            [
                'starts_on' => '2026-07-01',
                'ends_on' => '2027-06-30',
            ]
        );

        $calendar->activateYear($school, $year->id);

        $class = app(MasterCatalogService::class)
            ->saveSchoolClass(
                $school,
                [
                    'academic_year_id' => $year->id,
                    'grade' => 10,
                    'name' => 'CONCURRENCY',
                    'is_active' => true,
                ]
            );

        echo "Testing database verified.\n";
        echo "Initial quota: 1\n";
        echo "Initial students: 0\n";

        DB::beginTransaction();

        // Hold the school lock while both workers start.
        School::query()
            ->lockForUpdate()
            ->findOrFail($school->id);

        foreach (['0090000001', '0090000002'] as $nisn) {
            $process = new Process([
                PHP_BINARY,
                __FILE__,
                '--env=testing',
                'worker',
                (string) $school->id,
                (string) $class->id,
                $nisn,
            ], base_path());

            $process->setTimeout(60);

            $processes[] = $process;

            $process->start();
        }

        $deadline = microtime(true) + 20;

        while (true) {
            $ready = true;

            foreach ($processes as $process) {
                if (
                    ! str_contains(
                        $process->getOutput(),
                        'READY'
                    )
                ) {
                    $ready = false;

                    if (! $process->isRunning()) {
                        throw new RuntimeException(
                            'A worker stopped before becoming ready.'
                        );
                    }
                }
            }

            if ($ready) {
                break;
            }

            if (microtime(true) > $deadline) {
                throw new RuntimeException(
                    'Workers did not become ready.'
                );
            }

            usleep(50000);
        }

        // Give both workers an opportunity to reach the lock.
        usleep(200000);

        DB::commit();

        $results = [];

        foreach ($processes as $index => $process) {
            $process->wait();

            if (! $process->isSuccessful()) {
                throw new RuntimeException(
                    'Worker '.($index + 1).' failed: '
                    .$process->getErrorOutput()
                    .$process->getOutput()
                );
            }

            $output = $process->getOutput();

            if (str_contains($output, 'RESULT:created')) {
                $result = 'created';
            } elseif (
                str_contains(
                    $output,
                    'RESULT:quota_rejected'
                )
            ) {
                $result = 'quota_rejected';
            } else {
                throw new RuntimeException(
                    'Unexpected worker result.'
                );
            }

            $results[] = $result;

            echo 'Worker '.($index + 1).': '.$result."\n";
        }

        sort($results);

        $studentCount = $school->students()->count();

        $enrollmentCount = DB::table('student_enrollments')
            ->where('school_id', $school->id)
            ->count();

        echo "Final students: {$studentCount}\n";
        echo "Final enrollments: {$enrollmentCount}\n";

        $passed = $results === [
            'created',
            'quota_rejected',
        ] && $studentCount === 1
            && $enrollmentCount === 1;

        if (! $passed) {
            throw new RuntimeException(
                'Quota concurrency invariant failed.'
            );
        }
    } finally {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop(2);
            }
        }

        if ($school !== null) {
            DB::transaction(function () use ($school) {

                DB::table('student_enrollments')
                    ->where('school_id', $school->id)
                    ->delete();

                $school->students()->delete();

                $school->schoolClasses()->delete();

                $school->academicYears()->delete();

                $school->license()->delete();

                $school->delete();
            });

            echo "Temporary test school cleaned up.\n";
        }
    }

    if ($passed) {
        echo "PASS: MySQL quota concurrency test.\n";
    }
}

try {
    guardTestingDatabase();

    if (($argv[2] ?? '') === 'worker') {
        runWorker(
            (int) $argv[3],
            (int) $argv[4],
            (string) $argv[5]
        );
    } else {
        runProbe();
    }
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        "FAIL: ".$exception->getMessage().PHP_EOL
    );

    exit(1);
}