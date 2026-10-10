<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subjects', function (Blueprint $table) {
            $table->id();

            $table->string('name', 150)->unique();
            $table->string('code', 20)->unique()->comment('Short code e.g. MATH, ENG, BIO');
            $table->enum('category', [
                'core', 'sciences', 'humanities', 'languages',
                'technical', 'arts', 'sports', 'other',
            ])->default('core')->index();

            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('is_compulsory')->default(false)->index();

            $table->unsignedSmallInteger('pass_mark')->default(40)
                  ->comment('Minimum mark to pass this subject');
            $table->unsignedSmallInteger('max_mark')->default(100)
                  ->comment('Maximum achievable mark');

            $table->softDeletes();
            $table->timestamps();

            $table->index(['is_active', 'category']);
        });

        // Subject ↔ Class pivot
        Schema::create('class_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['class_id', 'subject_id']);
        });

        // Subject ↔ Teacher pivot (scoped to class + optional stream)
        Schema::create('teacher_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $table->timestamps();

            $table->unique(['teacher_id', 'subject_id', 'class_id', 'stream_id'], 'teacher_subject_class_stream_unique');
            $table->index(['subject_id', 'class_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_subjects');
        Schema::dropIfExists('class_subjects');
        Schema::dropIfExists('subjects');
    }
};
