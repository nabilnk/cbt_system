<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_individual_publications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_attempt_id');
            $table->unsignedInteger('score_revision');
            $table->decimal('score', 5, 2);
            $table->dateTime('published_at');
            $table->unique(['exam_attempt_id','score_revision'], 'eip_score_unique');
            $table->foreign(['school_id','exam_attempt_id'], 'eip_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
            $table->foreign(['exam_attempt_id','score_revision'], 'eip_score_fk')
                ->references(['exam_attempt_id','revision'])->on('exam_regular_scores')->restrictOnDelete();
        });
        Schema::create('exam_scoring_cohort_closures', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_version_id');
            $table->unsignedBigInteger('closed_by');
            $table->json('manifest');
            $table->dateTime('closed_at');
            $table->unique(['school_id','exam_version_id'], 'escc_scope_unique');
            $table->foreign(['school_id','exam_version_id'], 'escc_version_fk')->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
            $table->foreign(['school_id','closed_by'], 'escc_actor_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('exam_individual_publications')->exists() || DB::table('exam_scoring_cohort_closures')->exists()) {
            throw new RuntimeException('Publikasi individual dan penutupan kelompok harus dipertahankan.');
        }
        Schema::dropIfExists('exam_scoring_cohort_closures');
        Schema::dropIfExists('exam_individual_publications');
    }
};
