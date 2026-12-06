<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exam_result_publications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_period_id');
            $table->unsignedBigInteger('exam_package_id');
            $table->unsignedBigInteger('exam_version_id');
            $table->unsignedInteger('planned_revision');
            $table->char('cohort_fingerprint', 64);
            $table->char('publication_fingerprint', 64);
            $table->unsignedBigInteger('published_by');
            $table->dateTime('published_at');
            $table->unique(['school_id','exam_version_id','planned_revision'], 'erp_scope_unique');
            $table->unique(['school_id','id'], 'erp_school_id_unique');
            $table->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
            $table->foreign('published_by')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::create('exam_published_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('publication_id');
            $table->unsignedBigInteger('exam_attempt_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('regular_score_id');
            $table->unsignedInteger('score_revision');
            $table->decimal('score',5,2);
            $table->unique(['publication_id','exam_attempt_id'], 'epr_attempt_unique');
            $table->index(['school_id','student_id'], 'epr_student_idx');
            $table->foreign(['school_id','publication_id'],'epr_publication_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
            $table->foreign(['school_id','exam_attempt_id'],'epr_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
            $table->foreign('regular_score_id')->references('id')->on('exam_regular_scores')->restrictOnDelete();
            $table->foreign('student_id')->references('id')->on('users')->restrictOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('exam_published_results');
        Schema::dropIfExists('exam_result_publications');
    }
};