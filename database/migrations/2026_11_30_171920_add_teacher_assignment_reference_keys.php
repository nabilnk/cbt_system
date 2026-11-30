<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unique(
                ['school_id', 'id'],
                'users_school_identity_unique'
            );
        });

        Schema::table('semesters', function (Blueprint $table) {
            $table->unique(
                ['school_id', 'academic_year_id', 'id'],
                'semesters_school_year_identity_unique'
            );
        });

        Schema::table('school_classes', function (Blueprint $table) {
            $table->unique(
                ['school_id', 'academic_year_id', 'id'],
                'classes_school_year_identity_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('school_classes', function (Blueprint $table) {
            $table->dropUnique(
                'classes_school_year_identity_unique'
            );
        });

        Schema::table('semesters', function (Blueprint $table) {
            $table->dropUnique(
                'semesters_school_year_identity_unique'
            );
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(
                'users_school_identity_unique'
            );
        });
    }
};