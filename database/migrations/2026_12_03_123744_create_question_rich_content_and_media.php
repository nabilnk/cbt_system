<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_versions', function (Blueprint $table) {
            $table->json('rich_content')->nullable();
        });

        Schema::table('question_stimuli', function (Blueprint $table) {
            $table->longText('rich_source')->nullable();
        });

        Schema::create('question_media', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('origin_question_id');
            $table->unsignedBigInteger('created_by');
            $table->string('path', 255)->unique();
            $table->string('mime', 40);
            $table->unsignedInteger('bytes');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->timestamps();

            $table->foreign(
                ['school_id', 'subject_id', 'origin_question_id'],
                'qm_origin_fk'
            )->references(['school_id', 'subject_id', 'id'])
                ->on('questions')->restrictOnDelete();

            $table->foreign(['school_id', 'created_by'], 'qm_creator_fk')
                ->references(['school_id', 'id'])
                ->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_media');
        Schema::table('question_stimuli', function (Blueprint $table) {
            $table->dropColumn('rich_source');
        });
        Schema::table('question_versions', function (Blueprint $table) {
            $table->dropColumn('rich_content');
        });
    }
};