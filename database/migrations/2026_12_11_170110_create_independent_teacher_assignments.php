<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('independent_teacher_assignments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_period_id');
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('teacher_id');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['school_id','teacher_id','exam_period_id','subject_id'], 'ita_scope_unique');
            $table->foreign(['school_id','teacher_id'], 'ita_teacher_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
            $table->foreign(['school_id','exam_period_id'], 'ita_period_fk')->references(['school_id','id'])->on('exam_periods')->restrictOnDelete();
            $table->foreign(['school_id','subject_id'], 'ita_subject_fk')->references(['school_id','id'])->on('subjects')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('independent_teacher_assignments')->exists()) {
            throw new RuntimeException('Penugasan peserta independen harus dipertahankan.');
        }
        Schema::dropIfExists('independent_teacher_assignments');
    }
};
