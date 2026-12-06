<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('exam_response_research_runs', function(Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('exam_period_id');
            $t->unsignedBigInteger('exam_package_id');
            $t->unsignedBigInteger('exam_version_id');
            $t->string('algorithm',32);
            $t->char('run_key',64)->unique();
            $t->char('input_hash',64);
            $t->string('status',32);
            $t->json('input_snapshot');
            $t->json('output_snapshot');
            $t->dateTime('created_at');
            $t->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
            $t->index(['school_id','exam_version_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('exam_response_research_runs'); }
};