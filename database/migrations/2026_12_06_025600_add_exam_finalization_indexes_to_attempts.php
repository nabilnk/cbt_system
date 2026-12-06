<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('exam_attempts',function(Blueprint $table){
            $table->index(['status','main_deadline_at','id'],'ea_main_due_idx');
            $table->index(['status','practice_deadline_at','id'],'ea_practice_due_idx');
        });
    }
    public function down(): void
    {
        Schema::table('exam_attempts',function(Blueprint $table){
            $table->dropIndex('ea_main_due_idx'); $table->dropIndex('ea_practice_due_idx');
        });
    }
};