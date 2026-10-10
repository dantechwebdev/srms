<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teachers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('employee_number', 30)->unique();
            $table->string('first_name', 100)->index();
            $table->string('last_name', 100)->index();
            $table->string('middle_name', 100)->nullable();
            $table->date('date_of_birth');
            $table->enum('gender', ['male', 'female', 'other']);
            $table->enum('status', ['active', 'inactive', 'on_leave', 'suspended', 'resigned', 'retired'])
                  ->default('active')->index();

            $table->string('phone', 20);
            $table->string('email', 255)->nullable()->unique();
            $table->string('address', 500)->nullable();
            $table->string('qualification', 200)->nullable();
            $table->string('specialization', 200)->nullable();
            $table->date('date_joined');

            $table->string('tsc_number', 50)->nullable()->unique()->comment('Teachers Service Commission number');
            $table->string('national_id', 20)->nullable();
            $table->string('photo_path')->nullable();

            $table->softDeletes();
            $table->timestamps();

            $table->index(['status', 'date_joined']);
        });

        // Teacher ↔ Class pivot (includes class teacher designation)
        Schema::create('teacher_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->boolean('is_class_teacher')->default(false);
            $table->timestamps();

            $table->unique(['teacher_id', 'class_id']);
            $table->index(['class_id', 'is_class_teacher']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_classes');
        Schema::dropIfExists('teachers');
    }
};
