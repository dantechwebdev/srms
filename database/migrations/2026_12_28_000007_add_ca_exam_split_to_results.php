<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional CA/exam component scores (phase 5).
 *
 * Purely additive: both columns are nullable and existing single-score
 * rows are untouched. When a result is entered as a split, ResultService
 * stores the components and derives `score` as their sum server-side, so
 * grading, session reports and report-card snapshots keep reading the
 * one `score` column exactly as before (snapshot shape unchanged).
 * Forward-only; down() drops only these additive columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('results', function (Blueprint $table) {
            $table->decimal('ca_score', 6, 2)->nullable()->after('score');
            $table->decimal('exam_score', 6, 2)->nullable()->after('ca_score');
        });
    }

    public function down(): void
    {
        Schema::table('results', function (Blueprint $table) {
            $table->dropColumn(['ca_score', 'exam_score']);
        });
    }
};
