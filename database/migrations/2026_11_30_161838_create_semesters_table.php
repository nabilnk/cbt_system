<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('semesters', function (Blueprint $table) {
            $table->id();

            $table->foreignId('school_id')
                ->constrained('schools')
                ->restrictOnDelete();

            $table->unsignedBigInteger('academic_year_id');

            $table->unsignedTinyInteger('number');

            $table->date('starts_on');
            $table->date('ends_on');

            $table->boolean('is_active')->default(false);

            $table->timestamps();

            $table->foreign([
                'school_id',
                'academic_year_id',
            ])->references([
                'school_id',
                'id',
            ])->on('academic_years')
                ->restrictOnDelete();

            $table->unique([
                'academic_year_id',
                'number',
            ]);

            $table->index([
                'school_id',
                'is_active',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('semesters');
    }
};