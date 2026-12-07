<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void {
        Schema::create('exam_response_score_runs', function(Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('school_id');
            $t->unsignedBigInteger('exam_period_id'); $t->unsignedBigInteger('exam_package_id');
            $t->unsignedBigInteger('exam_version_id'); $t->unsignedInteger('planned_revision');
            $t->string('algorithm', 64); $t->char('input_hash',64); $t->char('run_key',64);
            $t->longText('input_snapshot'); $t->longText('output_snapshot'); $t->dateTime('created_at');
            $t->unique(['school_id','run_key']); $t->unique(['school_id','id']);
            $t->foreign('school_id')->references('id')->on('schools')->restrictOnDelete();
        });
        Schema::table('exam_published_results', function(Blueprint $t) {
            $t->unsignedBigInteger('regular_score_id')->nullable()->change();
            $t->unsignedBigInteger('response_run_id')->nullable();
            $t->foreign(['school_id','response_run_id'],'epr_response_run_fk')->references(['school_id','id'])->on('exam_response_score_runs')->restrictOnDelete();
        });
    }
    public function down(): void {
        if (DB::table('exam_response_score_runs')->exists() || DB::table('exam_published_results')->whereNotNull('response_run_id')->exists()) {
            throw new LogicException('Restore backup; official response history exists.');
        }
        Schema::table('exam_published_results', function(Blueprint $t) {
            $t->dropForeign('epr_response_run_fk'); $t->dropColumn('response_run_id');
            $t->unsignedBigInteger('regular_score_id')->nullable(false)->change();
        });
        Schema::dropIfExists('exam_response_score_runs');
    }
};