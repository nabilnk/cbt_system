<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_licenses', function (Blueprint $table) {
            $table->id();

            $table->foreignId('school_id')
                ->unique()
                ->constrained('schools')
                ->restrictOnDelete();

            $table->date('expires_on');

            $table->unsignedInteger('student_limit');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_licenses');
    }
};