<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_sessions', function (Blueprint $table) {
            $table->text('token_ciphertext')->nullable();
        });
        Schema::create('exam_token_access_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_session_id');
            $table->unsignedBigInteger('actor_id');
            $table->string('action', 16);
            $table->dateTime('created_at');
            $table->foreign(['school_id','exam_session_id'], 'eta_session_fk')->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
            $table->foreign(['school_id','actor_id'], 'eta_actor_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('exam_token_access_events')->exists()) {
            throw new RuntimeException('Histori akses token harus dipertahankan.');
        }
        Schema::dropIfExists('exam_token_access_events');
        Schema::table('exam_sessions', fn (Blueprint $table) => $table->dropColumn('token_ciphertext'));
    }
};
