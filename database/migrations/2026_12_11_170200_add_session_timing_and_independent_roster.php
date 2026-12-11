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
            $table->string('timing_mode', 16)->default('scheduled');
        });
        Schema::table('exam_session_participants', function (Blueprint $table) {
            $table->unsignedBigInteger('school_class_id')->nullable()->change();
            $table->dateTime('withdrawn_at')->nullable();
        });
        Schema::create('exam_enrollment_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_session_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('actor_id');
            $table->string('action', 16);
            $table->dateTime('created_at');
            $table->foreign(['school_id','exam_session_id'], 'eee_session_fk')->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
            $table->foreign(['school_id','student_id'], 'eee_student_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
            $table->foreign(['school_id','actor_id'], 'eee_actor_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('exam_sessions')->where('timing_mode','flexible')->exists()
            || DB::table('exam_session_participants')->whereNull('school_class_id')->exists()
            || DB::table('exam_enrollment_events')->exists()) {
            throw new RuntimeException('Data sesi fleksibel atau independen harus dipertahankan.');
        }
        Schema::dropIfExists('exam_enrollment_events');
        Schema::table('exam_session_participants', function (Blueprint $table) {
            $table->unsignedBigInteger('school_class_id')->nullable(false)->change();
            $table->dropColumn('withdrawn_at');
        });
        Schema::table('exam_sessions', function (Blueprint $table) {
            $table->dropColumn('timing_mode');
        });
    }
};
