<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 150);
            $table->enum('exam_type', ['opening','mid_term','end_term','mock_exam','continuous']);
            $table->enum('term', ['term_1','term_2','term_3']);
            $table->unsignedSmallInteger('year');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_published')->default(false)->index();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['class_id','year','term']);
        });

        Schema::create('results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_session_id')->constrained('exam_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();

            $table->decimal('score', 6, 2)->nullable();
            $table->string('grade', 5)->nullable();
            $table->string('remarks', 255)->nullable();
            $table->boolean('is_absent')->default(false);

            $table->softDeletes();
            $table->timestamps();

            $table->unique(['exam_session_id','student_id','subject_id'], 'result_session_student_subject_unique');
            $table->index(['exam_session_id','subject_id']);
            $table->index(['student_id','exam_session_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('results');
        Schema::dropIfExists('exam_sessions');
    }
};
