<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exam_session_admissions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_session_id');
            $table->unsignedBigInteger('student_id');
            $table->string('browser_hash', 64);
            $table->dateTime('admitted_at');
            $table->timestamps();
            $table->unique(['exam_session_id', 'student_id'], 'esa_student_unique');
            $table->unique(['school_id', 'id'], 'esa_school_id_unique');
            $table->index(['school_id', 'student_id'], 'esa_student_idx');
            $table->foreign(['school_id', 'exam_session_id'], 'esa_session_fk')
                ->references(['school_id', 'id'])->on('exam_sessions')->restrictOnDelete();
            $table->foreign(['school_id', 'student_id'], 'esa_user_fk')
                ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
            $table->foreign(['exam_session_id', 'student_id'], 'esa_participant_fk')
                ->references(['exam_session_id', 'student_id'])->on('exam_session_participants')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_session_admissions');
    }
};