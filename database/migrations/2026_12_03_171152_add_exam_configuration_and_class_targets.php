<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('exam_versions', function (Blueprint $table) {
            $table->json('exam_config')->nullable();
        });

        Schema::create('exam_version_classes', function (Blueprint $table) {
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('exam_version_id');
            $table->unsignedBigInteger('school_class_id');
            $table->primary(['exam_version_id', 'school_class_id'], 'evc_pk');
            $table->foreign(['school_id', 'exam_version_id'], 'evc_version_fk')
                ->references(['school_id', 'id'])->on('exam_versions')->restrictOnDelete();
            $table->foreign(['school_id', 'school_class_id'], 'evc_class_fk')
                ->references(['school_id', 'id'])->on('school_classes')->restrictOnDelete();
            $table->index(['school_id', 'school_class_id'], 'evc_class_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_version_classes');
        Schema::table('exam_versions', function (Blueprint $table) {
            $table->dropColumn('exam_config');
        });
    }
};