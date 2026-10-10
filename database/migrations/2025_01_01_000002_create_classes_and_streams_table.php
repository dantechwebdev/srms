<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_classes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('level', 50)->nullable()->comment('e.g. Form 1, Grade 5');
            $table->integer('capacity')->default(40);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('streams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->string('name', 100)->comment('e.g. East, West, Red');
            $table->integer('capacity')->default(40);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['class_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('streams');
        Schema::dropIfExists('school_classes');
    }
};
