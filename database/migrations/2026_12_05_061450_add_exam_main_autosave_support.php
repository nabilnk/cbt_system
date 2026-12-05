<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('exam_attempt_questions', function (Blueprint $table) {
            $table->boolean('flagged')->default(false);
        });
        Schema::create('exam_main_sync_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_attempt_id');
            $table->string('request_id',36);
            $table->string('fingerprint',64);
            $table->json('ack');
            $table->timestamps();
            $table->unique(['exam_attempt_id','request_id'],'emsr_request_unique');
            $table->foreign(['school_id','exam_attempt_id'],'emsr_attempt_fk')
                ->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('exam_main_sync_receipts');
        Schema::table('exam_attempt_questions',fn(Blueprint $table)=>$table->dropColumn('flagged'));
    }
};