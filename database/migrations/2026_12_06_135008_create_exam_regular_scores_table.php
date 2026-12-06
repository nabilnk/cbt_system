<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_regular_scores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_attempt_id');
            $table->unsignedInteger('revision');
            $table->string('algorithm', 32);
            $table->decimal('score', 5, 2);
            $table->char('input_hash', 64);
            $table->json('input_snapshot');
            $table->unsignedBigInteger('essay_grade_watermark')->default(0);
            $table->dateTime('calculated_at');
            $table->unique(['exam_attempt_id', 'revision'], 'ers_revision_unique');
            $table->index(['school_id', 'exam_attempt_id', 'essay_grade_watermark'], 'ers_school_attempt_watermark_idx');
            $table->foreign(['school_id', 'exam_attempt_id'], 'ers_attempt_fk')
                ->references(['school_id', 'id'])->on('exam_attempts')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_regular_scores');
    }
};