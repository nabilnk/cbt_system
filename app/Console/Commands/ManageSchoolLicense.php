<?php

namespace App\Console\Commands;

use App\Models\School;
use App\Services\Schools\LicenseService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ManageSchoolLicense extends Command
{
    protected $signature = 'cbt:license
        {school : Kode sekolah}
        {--until= : Tanggal akhir lisensi YYYY-MM-DD}
        {--quota= : Jumlah maksimal akun siswa}';

    protected $description =
        'Mengatur masa aktif dan kuota lisensi sekolah';

    public function handle(LicenseService $licenses): int
    {
        $validator = Validator::make([
            'school' => $this->argument('school'),
            'expires_on' => $this->option('until'),
            'student_limit' => $this->option('quota'),
        ], [
            'school' => ['required', 'string', 'max:50'],
            'expires_on' => ['required', 'date_format:Y-m-d'],
            'student_limit' => [
                'required',
                'integer',
                'min:1',
                'max:1000000',
            ],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $data = $validator->validated();

        $school = School::query()
            ->where('code', $data['school'])
            ->first();

        if (! $school) {
            $this->error('Sekolah tidak ditemukan.');

            return self::FAILURE;
        }

        $current = $licenses->summary($school);

        $this->table(
            ['Pengaturan', 'Saat ini', 'Baru'],
            [
                [
                    'Sekolah',
                    $school->name,
                    $school->name,
                ],
                [
                    'Masa aktif',
                    $current['expires_on'] ?? '-',
                    $data['expires_on'],
                ],
                [
                    'Kuota siswa',
                    $current['student_limit'] ?? '-',
                    $data['student_limit'],
                ],
            ]
        );

        if (! $this->confirm('Simpan lisensi sekolah ini?')) {
            $this->warn('Perubahan dibatalkan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($school, $data) {
            $lockedSchool = School::query()
                ->lockForUpdate()
                ->findOrFail($school->id);

            $lockedSchool->license()->updateOrCreate(
                [],
                [
                    'expires_on' => $data['expires_on'],
                    'student_limit' => (int) $data['student_limit'],
                ]
            );
        });

        $this->info('Lisensi sekolah berhasil diperbarui.');

        return self::SUCCESS;
    }
}