<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('exam_attempts',fn(Blueprint $t)=>$t->unsignedSmallInteger('extra_minutes')->default(0));
        Schema::create('exam_attempt_heartbeats',function(Blueprint $t){
            $t->id(); $t->unsignedBigInteger('school_id'); $t->unsignedBigInteger('exam_attempt_id');
            $t->string('binding_hash',64); $t->dateTime('seen_at');
            $t->unique('exam_attempt_id','eah_attempt_unique');
            $t->index(['school_id','seen_at'],'eah_school_seen_idx');
            $t->foreign(['school_id','exam_attempt_id'],'eah_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
        });
        Schema::create('exam_time_extensions',function(Blueprint $t){
            $t->id(); $t->unsignedBigInteger('school_id'); $t->unsignedBigInteger('exam_attempt_id');
            $t->unsignedBigInteger('actor_id'); $t->unsignedSmallInteger('minutes'); $t->unsignedSmallInteger('total_after');
            $t->dateTime('before_deadline'); $t->dateTime('after_deadline'); $t->dateTime('occurred_at'); $t->string('reason',500);
            $t->unique(['exam_attempt_id','total_after'],'ete_total_unique');
            $t->index(['school_id','exam_attempt_id','id'],'ete_history_idx');
            $t->foreign(['school_id','exam_attempt_id'],'ete_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
            $t->foreign(['school_id','actor_id'],'ete_actor_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('exam_time_extensions'); Schema::dropIfExists('exam_attempt_heartbeats');
        Schema::table('exam_attempts',fn(Blueprint $t)=>$t->dropColumn('extra_minutes'));
    }
};