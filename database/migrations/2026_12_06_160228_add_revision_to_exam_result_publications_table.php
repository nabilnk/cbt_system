<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('exam_result_publications', function (Blueprint $table) {
            $table->unsignedInteger('publication_revision')->default(1);
            $table->unsignedBigInteger('previous_publication_id')->nullable();
            $table->string('revision_reason',500)->nullable();
            $table->unique(['school_id','exam_version_id','planned_revision','publication_revision'],'erp_scope_revision_unique');
            $table->foreign(['school_id','previous_publication_id'],'erp_previous_fk')->references(['school_id','id'])->on('exam_result_publications')->restrictOnDelete();
        });
        Schema::table('exam_result_publications', fn(Blueprint $table) => $table->dropUnique('erp_scope_unique'));
    }
    public function down(): void
    {
        if (DB::table('exam_result_publications')->where('publication_revision','>',1)->exists()) {
            throw new LogicException('Cannot remove publication history. Restore an approved backup instead.');
        }
        Schema::table('exam_result_publications', fn(Blueprint $table) => $table->unique(['school_id','exam_version_id','planned_revision'],'erp_scope_unique'));
        Schema::table('exam_result_publications', function (Blueprint $table) {
            $table->dropForeign('erp_previous_fk');
            $table->dropUnique('erp_scope_revision_unique');
            $table->dropColumn(['publication_revision','previous_publication_id','revision_reason']);
        });
    }
};