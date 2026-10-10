<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();

            $table->date('date')->index();
            $table->enum('status', ['present', 'absent', 'late', 'excused'])->default('present');
            $table->string('remarks', 255)->nullable();

            $table->timestamps();

            // A student can only have one attendance record per day
            $table->unique(['student_id', 'date'], 'attendance_student_date_unique');

            // Indexes for common queries
            $table->index(['class_id', 'date']);
            $table->index(['class_id', 'stream_id', 'date']);
            $table->index(['student_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
