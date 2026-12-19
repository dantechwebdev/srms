<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_level_calendar_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained('terms')->cascadeOnDelete();
            // Null means inherit that date from the shared Term record.
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->json('holiday_dates')->nullable();
            $table->date('midterm_start_date')->nullable();
            $table->date('midterm_end_date')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['school_level_id', 'term_id'], 'level_term_calendar_override_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_level_calendar_overrides');
    }
};
