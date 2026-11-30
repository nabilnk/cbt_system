<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_classes', function (Blueprint $table) {
            $table->id();

            $table->foreignId('school_id')
                ->constrained('schools')
                ->restrictOnDelete();

            $table->unsignedBigInteger('academic_year_id');

            $table->unsignedTinyInteger('grade');

            $table->string('name', 40);

            $table->boolean('is_active')->default(true);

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
                'grade',
                'name',
            ]);

            $table->unique(['school_id', 'id']);

            $table->index([
                'school_id',
                'academic_year_id',
                'is_active',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_classes');
    }
};