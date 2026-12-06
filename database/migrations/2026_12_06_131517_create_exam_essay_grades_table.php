<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_essay_grades', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_attempt_id');
            $table->unsignedBigInteger('question_version_id');
            $table->unsignedBigInteger('actor_id');
            $table->unsignedInteger('revision');
            $table->json('awarded_points');
            $table->decimal('normalized_credit', 12, 10);
            $table->string('reason', 500)->nullable();
            $table->dateTime('graded_at');

            $table->unique(['exam_attempt_id', 'question_version_id', 'revision'], 'eeg_revision_unique');
            $table->index(['school_id', 'exam_attempt_id', 'question_version_id'], 'eeg_school_attempt_idx');
            $table->foreign(['school_id', 'exam_attempt_id'], 'eeg_attempt_fk')
                ->references(['school_id', 'id'])->on('exam_attempts')->restrictOnDelete();
            $table->foreign(['exam_attempt_id', 'question_version_id'], 'eeg_snapshot_fk')
                ->references(['exam_attempt_id', 'question_version_id'])->on('exam_attempt_questions')->restrictOnDelete();
            $table->foreign(['school_id', 'question_version_id'], 'eeg_version_fk')
                ->references(['school_id', 'id'])->on('question_versions')->restrictOnDelete();
            $table->foreign(['school_id', 'actor_id'], 'eeg_actor_fk')
                ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_essay_grades');
    }
};