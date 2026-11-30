<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_years', function (Blueprint $table) {
            $table->id();

            $table->foreignId('school_id')
                ->constrained('schools')
                ->restrictOnDelete();

            $table->string('label', 9);

            $table->date('starts_on');
            $table->date('ends_on');

            $table->boolean('is_active')->default(false);

            $table->timestamps();

            $table->unique(['school_id', 'label']);

            $table->unique(['school_id', 'id']);

            $table->index(['school_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('academic_years');
    }
};