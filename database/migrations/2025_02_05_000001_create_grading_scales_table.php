<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Configurable grading scales.
 *
 * The original GradingService hardcoded a 12-point KCSE-style scale directly
 * in PHP (A=12 down to E=1), with a code comment admitting the boundaries
 * should eventually come from settings. `SettingsService::gradingSettings()`
 * already exposed a `grading_scale` key, but nothing actually read it — the
 * setting existed without driving behavior.
 *
 * This migration makes a grading scale a real, school-editable database
 * record rather than PHP code: `grading_scales` names a scale (a school can
 * have more than one defined, but exactly one active at a time — e.g. a
 * WAEC-style A1–F9 scale, or a school's own 5-point scale), and
 * `grade_bands` holds its score ranges, each with a grade label, grade
 * point, description, and a pass/fail flag. GradingService is rewritten to
 * read the active scale's bands rather than a hardcoded array (see
 * GradingService::grade()) — this is the schema half of finishing that
 * design, not replacing it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grading_scales', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->comment('e.g. WAEC 9-Point, Standard 5-Point');
            $table->boolean('is_active')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('grade_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grading_scale_id')->constrained('grading_scales')->cascadeOnDelete();
            $table->unsignedTinyInteger('min_score');
            $table->unsignedTinyInteger('max_score');
            $table->string('grade', 5)->comment('e.g. A1, B2, C4, F9');
            $table->unsignedTinyInteger('grade_point')->comment('Numeric point value used for averaging, e.g. GPA-style computation');
            $table->string('description', 100)->nullable()->comment('e.g. Excellent, Good, Pass, Fail');
            $table->boolean('is_pass')->default(true);
            $table->timestamps();

            $table->index(['grading_scale_id', 'min_score', 'max_score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grade_bands');
        Schema::dropIfExists('grading_scales');
    }
};
