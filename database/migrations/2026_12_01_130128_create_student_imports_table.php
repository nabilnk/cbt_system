<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_imports', function (Blueprint $table) {
            $table->id();

            $table->foreignId('school_id')
                ->constrained('schools')
                ->restrictOnDelete();

            $table->unsignedBigInteger('admin_id');

            $table->uuid('token')->unique();

            $table->unsignedInteger('student_count');

            $table->timestamps();

            $table->foreign(
                ['school_id', 'admin_id'],
                'si_admin_fk'
            )->references(['school_id', 'id'])
                ->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_imports');
    }
};