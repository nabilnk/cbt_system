<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_assignments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('school_id')
                ->constrained('schools')
                ->restrictOnDelete();

            $table->unsignedBigInteger('teacher_id');
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('academic_year_id');
            $table->unsignedBigInteger('semester_id');
            $table->unsignedBigInteger('school_class_id');

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            $table->foreign(
                ['school_id', 'teacher_id'],
                'ta_teacher_fk'
            )->references(['school_id', 'id'])
                ->on('users')
                ->restrictOnDelete();

            $table->foreign(
                ['school_id', 'subject_id'],
                'ta_subject_fk'
            )->references(['school_id', 'id'])
                ->on('subjects')
                ->restrictOnDelete();

            $table->foreign(
                ['school_id', 'academic_year_id'],
                'ta_year_fk'
            )->references(['school_id', 'id'])
                ->on('academic_years')
                ->restrictOnDelete();

            $table->foreign(
                ['school_id', 'academic_year_id', 'semester_id'],
                'ta_semester_fk'
            )->references(['school_id', 'academic_year_id', 'id'])
                ->on('semesters')
                ->restrictOnDelete();

            $table->foreign(
                ['school_id', 'academic_year_id', 'school_class_id'],
                'ta_class_fk'
            )->references(['school_id', 'academic_year_id', 'id'])
                ->on('school_classes')
                ->restrictOnDelete();

            $table->unique(
                [
                    'teacher_id',
                    'subject_id',
                    'semester_id',
                    'school_class_id',
                ],
                'ta_assignment_unique'
            );

            $table->unique(
                ['school_id', 'id'],
                'ta_school_identity_unique'
            );

            $table->index(
                ['school_id', 'teacher_id', 'is_active'],
                'ta_teacher_status_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_assignments');
    }
};