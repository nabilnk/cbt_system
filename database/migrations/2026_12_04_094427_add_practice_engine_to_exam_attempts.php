<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dateTime('practice_started_at')->nullable();
            $table->dateTime('practice_deadline_at')->nullable();
            $table->dateTime('practice_finished_at')->nullable();
            $table->string('practice_finish_reason', 16)->nullable();
            $table->unsignedBigInteger('practice_revision')->default(0);
        });
        Schema::create('exam_practice_answers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_attempt_id');
            $table->unsignedBigInteger('question_version_id');
            $table->json('answer')->nullable();
            $table->dateTime('saved_at');
            $table->timestamps();
            $table->unique(['exam_attempt_id','question_version_id'],'epa_attempt_question_unique');
            $table->foreign(['school_id','exam_attempt_id'],'epa_attempt_fk')
                ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
            $table->foreign(['school_id','question_version_id'],'epa_question_fk')
                ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('exam_practice_answers');
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropColumn(['practice_started_at','practice_deadline_at','practice_finished_at',
                'practice_finish_reason','practice_revision']);
        });
    }
};