<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('exam_versions', function (Blueprint $table) {
            $table->json('practice_config')->nullable();
        });
        Schema::create('exam_version_practice_questions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_version_id');
            $table->unsignedBigInteger('question_version_id');
            $table->unsignedInteger('position');
            $table->timestamps();
            $table->unique(['exam_version_id','question_version_id'], 'evpq_version_question_unique');
            $table->unique(['exam_version_id','position'], 'evpq_position_unique');
            $table->foreign(['school_id','exam_version_id'], 'evpq_exam_fk')
                ->references(['school_id','id'])->on('exam_versions')->restrictOnDelete();
            $table->foreign(['school_id','question_version_id'], 'evpq_question_fk')
                ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('exam_version_practice_questions');
        Schema::table('exam_versions', fn (Blueprint $table) => $table->dropColumn('practice_config'));
    }
};