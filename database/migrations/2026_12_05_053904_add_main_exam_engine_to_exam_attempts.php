<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dateTime('main_started_at')->nullable();
            $table->dateTime('main_deadline_at')->nullable();
            $table->unsignedBigInteger('main_revision')->default(0);
            $table->unsignedInteger('current_position')->default(0);
        });
        Schema::create('exam_attempt_questions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_attempt_id');
            $table->unsignedBigInteger('question_version_id');
            $table->unsignedInteger('position');
            $table->unsignedInteger('weight_points');
            $table->json('option_order');
            $table->json('answer')->nullable();
            $table->dateTime('saved_at')->nullable();
            $table->timestamps();
            $table->unique(['exam_attempt_id','position'],'eaq_position_unique');
            $table->unique(['exam_attempt_id','question_version_id'],'eaq_question_unique');
            $table->foreign(['school_id','exam_attempt_id'],'eaq_attempt_fk')
                ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
            $table->foreign(['school_id','question_version_id'],'eaq_question_fk')
                ->references(['school_id','id'])->on('question_versions')->restrictOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('exam_attempt_questions');
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropColumn(['main_started_at','main_deadline_at','main_revision','current_position']);
        });
    }
};