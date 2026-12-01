<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_enrollments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('school_id')
                ->constrained('schools')
                ->restrictOnDelete();

            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('academic_year_id');
            $table->unsignedBigInteger('school_class_id');

            $table->unsignedTinyInteger('current_slot')
                ->nullable()
                ->default(1);

            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();

            $table->timestamps();

            $table->foreign(
                ['school_id', 'student_id'],
                'se_student_fk'
            )->references(['school_id', 'id'])
                ->on('users')
                ->restrictOnDelete();

            $table->foreign(
                ['school_id', 'academic_year_id'],
                'se_year_fk'
            )->references(['school_id', 'id'])
                ->on('academic_years')
                ->restrictOnDelete();

            $table->foreign(
                ['school_id', 'academic_year_id', 'school_class_id'],
                'se_class_fk'
            )->references(['school_id', 'academic_year_id', 'id'])
                ->on('school_classes')
                ->restrictOnDelete();

            $table->unique(
                [
                    'school_id',
                    'student_id',
                    'academic_year_id',
                    'current_slot',
                ],
                'se_current_unique'
            );

            $table->index(
                ['school_id', 'school_class_id', 'current_slot'],
                'se_class_current_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_enrollments');
    }
};