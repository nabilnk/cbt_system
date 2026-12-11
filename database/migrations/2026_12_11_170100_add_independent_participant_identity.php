<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('participant_number', 40)->nullable();
            $table->unique(['school_id', 'participant_number'], 'users_school_participant_number_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('participant_number')->exists()) {
            throw new RuntimeException('Nomor peserta harus dipertahankan untuk akses akun.');
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_school_participant_number_unique');
            $table->dropColumn('participant_number');
        });
    }
};
