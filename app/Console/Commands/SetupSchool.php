<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\School;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SetupSchool extends Command
{
    protected $signature = 'cbt:setup-school';

    protected $description =
        'Membuat sekolah dan akun administrator pertama';

    public function handle(): int
    {
        $this->info('CBT System - Initial School Setup');

        $schoolName = trim((string) $this->ask(
            'Nama sekolah'
        ));

        $schoolCode = strtolower(trim((string) $this->ask(
            'Kode sekolah',
            'sekolah-demo'
        )));

        $adminName = trim((string) $this->ask(
            'Nama administrator'
        ));

        $adminEmail = strtolower(trim((string) $this->ask(
            'Email administrator'
        )));

        $password = (string) $this->secret(
            'Password administrator',
            false
        );

        $passwordConfirmation = (string) $this->secret(
            'Ulangi password administrator',
            false
        );

        $validator = Validator::make([
            'school_name' => $schoolName,
            'school_code' => $schoolCode,
            'admin_name' => $adminName,
            'admin_email' => $adminEmail,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'school_name' => [
                'required',
                'string',
                'max:255',
            ],

            'school_code' => [
                'required',
                'string',
                'max:50',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                'unique:schools,code',
            ],

            'admin_name' => [
                'required',
                'string',
                'max:255',
            ],

            'admin_email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
            ],

            'password' => [
                'required',
                'string',
                'min:12',
                'max:64',
                'confirmed',
            ],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        if (strlen($password) > 72) {
            $this->error(
                'Password tidak boleh melebihi 72 byte.'
            );

            return self::FAILURE;
        }

        $this->table(
            ['Informasi', 'Value'],
            [
                ['Nama Sekolah', $schoolName],
                ['Kode Sekolah', $schoolCode],
                ['Nama Admin', $adminName],
                ['Email Admin', $adminEmail],
                ['Role', 'Administrator'],
            ]
        );

        if (! $this->confirm(
            'Apakah data tersebut sudah benar?',
            true
        )) {
            $this->warn('Pembuatan sekolah dibatalkan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use (
            $schoolName,
            $schoolCode,
            $adminName,
            $adminEmail,
            $password
        ) {
            $school = School::create([
                'name' => $schoolName,
                'code' => $schoolCode,
                'timezone' => 'Asia/Jakarta',
            ]);

            $admin = new User();

            $admin->name = $adminName;
            $admin->email = $adminEmail;
            $admin->password = $password;
            $admin->role = UserRole::Admin;
            $admin->is_active = true;

            $admin->school()->associate($school);

            $admin->save();
        });

        $this->newLine();

        $this->info(
            'Sekolah dan administrator berhasil dibuat.'
        );

        return self::SUCCESS;
    }
}