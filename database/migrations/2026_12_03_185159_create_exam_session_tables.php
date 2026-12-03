<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exam_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('exam_period_id');
            $table->unsignedBigInteger('created_by');
            $table->string('code', 30);
            $table->string('name', 150);
            $table->string('timezone', 64);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->enum('status', ['draft','scheduled','cancelled'])->default('draft');
            $table->unsignedBigInteger('revision')->default(0);
            $table->enum('enrollment_mode', ['all','selected'])->default('all');
            $table->unsignedSmallInteger('token_ttl_minutes')->default(15);
            $table->string('token_hash')->nullable();
            $table->dateTime('token_valid_from')->nullable();
            $table->dateTime('token_expires_at')->nullable();
            $table->timestamps();
            $table->unique(['school_id','id'], 'es_school_id_unique');
            $table->unique(['school_id','exam_period_id','code'], 'es_period_code_unique');
            $table->index(['school_id','status','starts_at','ends_at'], 'es_window_idx');
            $table->foreign(['school_id','exam_period_id'], 'es_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
            $table->foreign(['school_id','created_by'], 'es_creator_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
        });
        Schema::create('exam_session_exams', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_session_id');
            $table->unsignedBigInteger('exam_version_id');
            $table->unsignedBigInteger('planned_revision');
            $table->unsignedInteger('position');
            $table->unsignedSmallInteger('main_minutes');
            $table->unsignedSmallInteger('practice_minutes');
            $table->unique(['exam_session_id','position'], 'ese_position_unique');
            $table->unique(['exam_session_id','exam_version_id'], 'ese_version_unique');
            $table->foreign(['school_id','exam_session_id'], 'ese_session_fk')->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
            $table->foreign(['school_id','exam_version_id'], 'ese_version_fk')->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
        });
        Schema::create('exam_session_classes', function (Blueprint $table) {
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_session_id');
            $table->unsignedBigInteger('school_class_id');
            $table->primary(['exam_session_id','school_class_id'], 'esc_pk');
            $table->foreign(['school_id','exam_session_id'], 'esc_session_fk')->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
            $table->foreign(['school_id','school_class_id'], 'esc_class_fk')->references(['school_id','id'])->on('school_classes')->restrictOnDelete();
        });
        Schema::create('exam_session_participants', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_session_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('school_class_id');
            $table->unique(['exam_session_id','student_id'], 'esp_student_unique');
            $table->index(['school_id','student_id'], 'esp_student_idx');
            $table->foreign(['school_id','exam_session_id'], 'esp_session_fk')->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
            $table->foreign(['school_id','student_id'], 'esp_student_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
            $table->foreign(['school_id','school_class_id'], 'esp_class_fk')->references(['school_id','id'])->on('school_classes')->restrictOnDelete();
        });
        Schema::create('exam_session_supervisors', function (Blueprint $table) {
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_session_id');
            $table->unsignedBigInteger('teacher_id');
            $table->primary(['exam_session_id','teacher_id'], 'ess_pk');
            $table->index(['school_id','teacher_id'], 'ess_teacher_idx');
            $table->foreign(['school_id','exam_session_id'], 'ess_session_fk')->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
            $table->foreign(['school_id','teacher_id'], 'ess_teacher_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('exam_session_supervisors');
        Schema::dropIfExists('exam_session_participants');
        Schema::dropIfExists('exam_session_classes');
        Schema::dropIfExists('exam_session_exams');
        Schema::dropIfExists('exam_sessions');
    }
};