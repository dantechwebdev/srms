<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * First-class academic session/term structure.
 *
 * The original SRMS carried `term` and `year` as plain scalar columns on
 * `exam_sessions` only. That is preserved for backward compatibility (existing
 * data, services, and tests keep working unmodified), but it means "the
 * current term" was never a school-wide, queryable concept with real dates —
 * only a tag stamped on individual exam batches.
 *
 * This migration adds `academic_sessions` (e.g. "2025/2026") and `terms`
 * (First/Second/Third Term, with opening/closing dates and a single
 * `is_current` flag per school) as real entities that attendance, enrollment,
 * fees, and exams can all reference consistently. Nigerian schools operate on
 * a 3-term session; this structure supports that without hardcoding the count
 * — a school could configure 2 or 4 terms if it genuinely needed to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('academic_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 20)->unique()->comment('e.g. 2025/2026');
            $table->unsignedSmallInteger('start_year');
            $table->unsignedSmallInteger('end_year');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_current')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->string('name', 50)->comment('e.g. First Term, Second Term, Third Term');
            $table->unsignedTinyInteger('sequence')->comment('1, 2, 3 — order within the session');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_current')->default(false)->index();
            $table->timestamps();

            $table->unique(['academic_session_id', 'sequence']);
        });

        // Additive, nullable FKs onto existing tables — the original scalar
        // `term` (enum) and `year` columns on exam_sessions are left intact
        // for backward compatibility with existing rows, services, and
        // tests. New code should prefer `term_id`/`academic_session_id`.
        Schema::table('exam_sessions', function (Blueprint $table) {
            $table->foreignId('academic_session_id')->nullable()->after('class_id')
                  ->constrained('academic_sessions')->nullOnDelete();
            $table->foreignId('term_id')->nullable()->after('academic_session_id')
                  ->constrained('terms')->nullOnDelete();
        });

        Schema::table('attendances', function (Blueprint $table) {
            $table->foreignId('term_id')->nullable()->after('stream_id')
                  ->constrained('terms')->nullOnDelete();
            $table->index(['term_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropConstrainedForeignId('term_id');
        });

        Schema::table('exam_sessions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('term_id');
            $table->dropConstrainedForeignId('academic_session_id');
        });

        Schema::dropIfExists('terms');
        Schema::dropIfExists('academic_sessions');
    }
};
