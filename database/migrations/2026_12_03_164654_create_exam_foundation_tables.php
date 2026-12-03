<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('exam_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('academic_year_id');
            $table->unsignedBigInteger('semester_id');
            $table->string('code', 30);
            $table->string('name', 150);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('revision')->default(0);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'id'], 'ep_school_id_unique');
            $table->unique(['school_id', 'semester_id', 'code'], 'ep_sem_code_unique');
            $table->foreign(['school_id', 'academic_year_id'], 'ep_year_fk')
                ->references(['school_id', 'id'])->on('academic_years')->restrictOnDelete();
            $table->foreign(['school_id', 'academic_year_id', 'semester_id'], 'ep_sem_fk')
                ->references(['school_id', 'academic_year_id', 'id'])->on('semesters')->restrictOnDelete();
            $table->foreign(['school_id', 'created_by'], 'ep_creator_fk')
                ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
            $table->index(['school_id', 'archived_at', 'starts_on'], 'ep_listing_idx');
        });

        Schema::create('exam_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('exam_period_id');
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $table->unique(['school_id', 'id'], 'ex_pkg_school_id_unique');
            $table->foreign(['school_id', 'exam_period_id'], 'ex_pkg_period_fk')
                ->references(['school_id', 'id'])->on('exam_periods')->restrictOnDelete();
            $table->foreign(['school_id', 'subject_id'], 'ex_pkg_subject_fk')
                ->references(['school_id', 'id'])->on('subjects')->restrictOnDelete();
            $table->foreign(['school_id', 'created_by'], 'ex_pkg_creator_fk')
                ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
            $table->index(['school_id', 'exam_period_id', 'subject_id'], 'ex_pkg_listing_idx');
        });

        Schema::create('exam_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_package_id');
            $table->unsignedBigInteger('created_by');
            $table->unsignedInteger('version_number');
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('draft_revision')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['school_id', 'id'], 'ex_ver_school_id_unique');
            $table->unique(['exam_package_id', 'version_number'], 'ex_ver_number_unique');
            $table->foreign(['school_id', 'exam_package_id'], 'ex_ver_package_fk')
                ->references(['school_id', 'id'])->on('exam_packages')->restrictOnDelete();
            $table->foreign(['school_id', 'created_by'], 'ex_ver_creator_fk')
                ->references(['school_id', 'id'])->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_versions');
        Schema::dropIfExists('exam_packages');
        Schema::dropIfExists('exam_periods');
    }
};