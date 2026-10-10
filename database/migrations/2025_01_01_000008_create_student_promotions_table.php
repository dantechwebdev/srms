<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_promotions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('from_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('to_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('from_stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $table->foreignId('to_stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();

            $table->unsignedSmallInteger('from_year');
            $table->unsignedSmallInteger('to_year');
            $table->enum('status', ['promoted','repeated','graduated','withdrawn'])->index();
            $table->text('remarks')->nullable();
            $table->timestamp('promoted_at')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'from_year']);
            $table->index(['from_class_id', 'from_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_promotions');
    }
};
