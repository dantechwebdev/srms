<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-academic-session enrollment history.
 *
 * The original SRMS stored a student's class/stream placement only as
 * current-state columns on `students` (class_id, stream_id). That is
 * preserved — it remains the fast, simple "what class is this student in
 * right now" lookup used throughout the existing UI and services — but it
 * meant there was no direct, queryable record of which class a student was
 * in during a past session; that history was only reconstructable indirectly
 * via `student_promotions` events.
 *
 * `enrollments` makes "student X was in class Y, stream Z, during session S"
 * a first-class, directly queryable fact for every session a student has
 * been part of, independent of promotions. `PromotionService` is updated to
 * write both a promotion-ledger row (preserved, unchanged) and an enrollment
 * row (new) for the destination session, so both views of history stay in
 * sync going forward without either being removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $table->enum('status', ['active', 'repeated', 'promoted', 'transferred', 'withdrawn', 'graduated'])
                  ->default('active')->index();
            $table->date('enrolled_on')->nullable();
            $table->date('left_on')->nullable();
            $table->timestamps();

            // One enrollment record per student per session — a student
            // does not occupy two classes within the same academic session.
            $table->unique(['student_id', 'academic_session_id'], 'enrollment_student_session_unique');
            $table->index(['class_id', 'academic_session_id']);
            $table->index(['academic_session_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
