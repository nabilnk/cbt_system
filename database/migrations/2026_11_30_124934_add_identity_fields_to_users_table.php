<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('users')->exists()) {
            throw new \RuntimeException(
                'Tabel users harus kosong sebelum migration identity dijalankan.'
            );
        }

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('school_id')
                ->constrained('schools')
                ->restrictOnDelete();

            $table->enum('role', [
                'admin',
                'teacher',
                'student',
            ]);

            $table->string('nisn', 10)->nullable();

            $table->boolean('is_active')->default(true);

            $table->string('email')->nullable()->change();

            $table->unique(['school_id', 'nisn']);

            $table->index([
                'school_id',
                'role',
                'is_active',
            ]);
        });
    }

    public function down(): void
    {
        if (DB::table('users')->exists()) {
            throw new \RuntimeException(
                'Rollback ditolak karena tabel users sudah berisi data.'
            );
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['school_id']);

            $table->dropUnique(['school_id', 'nisn']);

            $table->dropIndex([
                'school_id',
                'role',
                'is_active',
            ]);

            $table->dropColumn([
                'school_id',
                'role',
                'nisn',
                'is_active',
            ]);

            $table->string('email')->nullable(false)->change();
        });
    }
};