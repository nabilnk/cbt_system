<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('exam_attempts',function(Blueprint $table){
            $table->unsignedInteger('violation_total')->default(0);
            $table->unsignedInteger('violation_cycle')->default(0);
            $table->unsignedBigInteger('security_epoch')->default(0);
            $table->dateTime('blocked_at')->nullable();
            $table->dateTime('last_violation_at')->nullable();
        });
        Schema::create('exam_security_events',function(Blueprint $table){
            $table->id(); $table->unsignedBigInteger('school_id'); $table->unsignedBigInteger('exam_attempt_id');
            $table->unsignedBigInteger('actor_id'); $table->uuid('event_id')->nullable();
            $table->unsignedBigInteger('security_epoch'); $table->string('kind',32);
            $table->boolean('counted')->default(false); $table->boolean('blocked_after')->default(false);
            $table->unsignedInteger('total_after'); $table->unsignedInteger('cycle_after');
            $table->string('reason',500)->nullable(); $table->dateTime('occurred_at'); $table->timestamps();
            $table->unique(['exam_attempt_id','event_id'],'ese_event_unique');
            $table->index(['school_id','exam_attempt_id','id'],'ese_history_idx');
            $table->foreign(['school_id','exam_attempt_id'],'ese_attempt_fk')->references(['school_id','id'])->on('exam_attempts')->restrictOnDelete();
            $table->foreign(['school_id','actor_id'],'ese_actor_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('exam_security_events');
        Schema::table('exam_attempts',fn(Blueprint $table)=>$table->dropColumn(['violation_total','violation_cycle','security_epoch','blocked_at','last_violation_at']));
    }
};