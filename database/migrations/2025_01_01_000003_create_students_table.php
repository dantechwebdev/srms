<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();

            $table->string('admission_number', 30)->unique();
            $table->string('first_name', 100)->index();
            $table->string('last_name', 100)->index();
            $table->string('middle_name', 100)->nullable();
            $table->date('date_of_birth');
            $table->enum('gender', ['male', 'female', 'other']);
            $table->enum('status', ['active', 'inactive', 'transferred', 'graduated', 'suspended', 'archived'])
                  ->default('active')->index();
            $table->date('admission_date');

            // Guardian
            $table->string('guardian_name', 200);
            $table->string('guardian_phone', 20);
            $table->string('guardian_email', 255)->nullable();
            $table->string('guardian_relationship', 50);

            // Identifiers
            $table->string('nemis_number', 50)->nullable()->unique();
            $table->string('birth_certificate_number', 50)->nullable();

            $table->string('address', 500)->nullable();
            $table->string('photo_path')->nullable();

            $table->softDeletes();
            $table->timestamps();

            // Indexes for common searches
            $table->index(['class_id', 'status']);
            $table->index(['stream_id', 'status']);
            $table->index(['status', 'admission_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
