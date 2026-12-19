<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollment_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('previous_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('new_class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('previous_stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $table->foreignId('new_stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->text('reason')->nullable();
            $table->timestamp('changed_at');
            $table->timestamps();

            $table->index(['student_id', 'changed_at']);
            $table->index(['enrollment_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollment_changes');
    }
};
