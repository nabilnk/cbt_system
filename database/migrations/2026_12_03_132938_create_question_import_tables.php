<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('question_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->restrictOnDelete();
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('actor_id');
            $table->uuid('token')->unique();
            $table->enum('format', ['xlsx', 'docx']);
            $table->unsignedInteger('question_count');
            $table->timestamps();
            $table->foreign(['school_id','subject_id'],'qi_subject_fk')->references(['school_id','id'])->on('subjects')->restrictOnDelete();
            $table->foreign(['school_id','actor_id'],'qi_actor_fk')->references(['school_id','id'])->on('users')->restrictOnDelete();
            $table->unique(['school_id','subject_id','id'],'qi_school_subject_id_unique');
            $table->index(['school_id','actor_id','created_at'],'qi_school_actor_date_index');
        });
        Schema::create('question_import_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('question_import_id');
            $table->unsignedBigInteger('question_id')->unique();
            $table->foreign(['school_id','subject_id','question_import_id'],'qii_import_fk')->references(['school_id','subject_id','id'])->on('question_imports')->restrictOnDelete();
            $table->foreign(['school_id','subject_id','question_id'],'qii_question_fk')->references(['school_id','subject_id','id'])->on('questions')->restrictOnDelete();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('question_import_items');
        Schema::dropIfExists('question_imports');
    }
};