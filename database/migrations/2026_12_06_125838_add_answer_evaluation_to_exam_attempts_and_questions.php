<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->string('evaluation_status', 32)->nullable();
            $table->dateTime('evaluated_at')->nullable();
            $table->string('evaluation_error_code', 64)->nullable();

            $table->index(
                ['evaluation_status', 'id'],
                'ea_evaluation_pending_idx'
            );
        });

        Schema::table('exam_attempt_questions', function (Blueprint $table) {
            $table->string('evaluation_status', 32)->nullable();
            $table->decimal('normalized_credit', 12, 10)->nullable();
            $table->dateTime('evaluated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('exam_attempt_questions', function (Blueprint $table) {
            $table->dropColumn([
                'evaluation_status',
                'normalized_credit',
                'evaluated_at',
            ]);
        });

        Schema::table('exam_attempts', function (Blueprint $table) {
            $table->dropIndex('ea_evaluation_pending_idx');

            $table->dropColumn([
                'evaluation_status',
                'evaluated_at',
                'evaluation_error_code',
            ]);
        });
    }
};