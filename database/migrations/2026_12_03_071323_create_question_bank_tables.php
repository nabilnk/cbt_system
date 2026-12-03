<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Question Identity
        |--------------------------------------------------------------------------
        */

        Schema::create('questions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('school_id')
                ->constrained('schools')
                ->restrictOnDelete();

            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('created_by');

            $table->enum('type', [
                'single_choice',
                'multiple_choice',
                'categorical',
                'matching',
                'short_answer',
                'essay',
            ]);

            $table->timestamps();

            $table->foreign(
                ['school_id', 'subject_id'],
                'qb_subject_fk'
            )->references(['school_id', 'id'])
                ->on('subjects')
                ->restrictOnDelete();

            $table->foreign(
                ['school_id', 'created_by'],
                'qb_creator_fk'
            )->references(['school_id', 'id'])
                ->on('users')
                ->restrictOnDelete();

            $table->unique(
                ['school_id', 'subject_id', 'id'],
                'qb_school_subject_identity_unique'
            );

            $table->index(
                ['school_id', 'subject_id', 'type'],
                'qb_school_subject_type_index'
            );

            $table->index(
                ['school_id', 'created_by'],
                'qb_school_creator_index'
            );
        });

        /*
        |--------------------------------------------------------------------------
        | Shared Question Stimuli
        |--------------------------------------------------------------------------
        */

        Schema::create('question_stimuli', function (Blueprint $table) {
            $table->id();

            $table->foreignId('school_id')
                ->constrained('schools')
                ->restrictOnDelete();

            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('created_by');

            $table->string('title', 150)->nullable();

            $table->longText('content');

            $table->timestamps();

            $table->foreign(
                ['school_id', 'subject_id'],
                'qst_subject_fk'
            )->references(['school_id', 'id'])
                ->on('subjects')
                ->restrictOnDelete();

            $table->foreign(
                ['school_id', 'created_by'],
                'qst_creator_fk'
            )->references(['school_id', 'id'])
                ->on('users')
                ->restrictOnDelete();

            $table->unique(
                ['school_id', 'subject_id', 'id'],
                'qst_school_subject_identity_unique'
            );
        });

        /*
        |--------------------------------------------------------------------------
        | Question Versions
        |--------------------------------------------------------------------------
        */

        Schema::create('question_versions', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('question_id');
            $table->unsignedBigInteger('created_by');

            $table->unsignedBigInteger('stimulus_id')
                ->nullable();

            $table->unsignedInteger('version_number');

            $table->enum('status', [
                'draft',
                'published',
            ])->default('draft');

            $table->string('title', 150);

            $table->string('competency', 255)
                ->nullable();

            $table->json('tags')->nullable();

            $table->longText('prompt')->nullable();

            $table->json('response_config')->nullable();

            $table->json('scoring_config')->nullable();

            $table->dateTime('published_at')->nullable();

            $table->timestamps();

            $table->foreign(
                ['school_id', 'subject_id', 'question_id'],
                'qv_question_fk'
            )->references(['school_id', 'subject_id', 'id'])
                ->on('questions')
                ->restrictOnDelete();

            $table->foreign(
                ['school_id', 'subject_id', 'stimulus_id'],
                'qv_stimulus_fk'
            )->references(['school_id', 'subject_id', 'id'])
                ->on('question_stimuli')
                ->restrictOnDelete();

            $table->foreign(
                ['school_id', 'created_by'],
                'qv_creator_fk'
            )->references(['school_id', 'id'])
                ->on('users')
                ->restrictOnDelete();

            $table->unique(
                ['question_id', 'version_number'],
                'qv_version_number_unique'
            );

            $table->unique(
                ['school_id', 'id'],
                'qv_school_identity_unique'
            );

            $table->index(
                ['school_id', 'status'],
                'qv_school_status_index'
            );
        });

        /*
        |--------------------------------------------------------------------------
        | Question Options
        |--------------------------------------------------------------------------
        */

        Schema::create('question_options', function (Blueprint $table) {
            $table->id();

            $table->unsignedBigInteger('school_id');

            $table->unsignedBigInteger('question_version_id');

            $table->string('option_key', 40);

            $table->string('group_key', 40)->nullable();

            $table->longText('content')->nullable();

            $table->unsignedInteger('position');

            $table->timestamps();

            $table->foreign(
                ['school_id', 'question_version_id'],
                'qo_version_fk'
            )->references(['school_id', 'id'])
                ->on('question_versions')
                ->restrictOnDelete();

            $table->unique(
                ['question_version_id', 'option_key'],
                'qo_option_key_unique'
            );

            $table->unique(
                ['question_version_id', 'position'],
                'qo_position_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('question_versions');
        Schema::dropIfExists('question_stimuli');
        Schema::dropIfExists('questions');
    }
};