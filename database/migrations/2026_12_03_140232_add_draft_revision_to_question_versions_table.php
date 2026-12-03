<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void
    {
        Schema::table('question_versions', function (Blueprint $table) {
            $table->unsignedBigInteger('draft_revision')->default(0);
        });
    }
    public function down(): void
    {
        Schema::table('question_versions', function (Blueprint $table) {
            $table->dropColumn('draft_revision');
        });
    }
};