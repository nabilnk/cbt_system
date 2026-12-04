<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exam_attempts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_session_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('exam_version_id');
            $table->unsignedBigInteger('planned_revision');
            $table->string('status', 24)->default('prepared');
            $table->dateTime('prepared_at');
            $table->dateTime('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['exam_session_id','student_id','exam_version_id'], 'ea_student_exam_unique');
            $table->unique(['school_id','id'], 'ea_school_id_unique');
            $table->index(['school_id','student_id','status'], 'ea_student_idx');
            $table->foreign(['school_id','exam_session_id'], 'ea_session_fk')
                ->references(['school_id','id'])->on('exam_sessions')->restrictOnDelete();
            $table->foreign(['school_id','student_id'], 'ea_user_fk')
                ->references(['school_id','id'])->on('users')->restrictOnDelete();
            $table->foreign(['school_id','exam_version_id'], 'ea_version_fk')
                ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
            $table->foreign(['exam_session_id','student_id'], 'ea_grant_fk')
                ->references(['exam_session_id','student_id'])->on('exam_session_admissions')->restrictOnDelete();
            $table->foreign(['exam_session_id','exam_version_id'], 'ea_scheduled_exam_fk')
                ->references(['exam_session_id','exam_version_id'])->on('exam_session_exams')->restrictOnDelete();
        });
        Schema::create('exam_admission_recoveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_session_admission_id');
            $table->string('reference', 16)->unique('ear_reference_unique');
            $table->string('from_browser_hash', 64);
            $table->string('to_browser_hash', 64);
            $table->string('reason', 500);
            $table->enum('status', ['pending','approved','rejected','superseded'])->default('pending');
            $table->dateTime('expires_at');
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->string('decision_reason', 500)->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->index(['school_id','status','expires_at'], 'ear_queue_idx');
            $table->index(['exam_session_admission_id','status'], 'ear_grant_idx');
            $table->foreign(['school_id','exam_session_admission_id'], 'ear_grant_fk')
                ->references(['school_id','id'])->on('exam_session_admissions')->restrictOnDelete();
            $table->foreign(['school_id','decided_by'], 'ear_decider_fk')
                ->references(['school_id','id'])->on('users')->restrictOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('exam_admission_recoveries');
        Schema::dropIfExists('exam_attempts');
    }
};