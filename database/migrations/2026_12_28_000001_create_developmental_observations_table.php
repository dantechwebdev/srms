<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('developmental_observations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->date('observed_on');
            $table->string('learning_area', 100);
            $table->text('observation');
            $table->text('strengths')->nullable();
            $table->text('next_steps')->nullable();
            $table->text('private_notes')->nullable();
            $table->text('public_summary')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['class_id', 'observed_on']);
            $table->index(['student_id', 'status', 'published_at'], 'dev_obs_student_publication_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('developmental_observations');
    }
};
