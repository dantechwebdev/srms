<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Teacher-operations audit/workflow tables (Phase B).
 *
 * None of these replace an existing source of truth:
 *  - attendance_corrections preserves the original register entry while a
 *    teacher-requested change waits for Level/Super Admin approval (admin
 *    edits are applied immediately but still logged here).
 *  - result_submissions tracks draft/submitted/returned per
 *    (exam session, subject, stream) on top of the single-score Result
 *    model; the exam session's own is_published flag is unchanged.
 *  - report_card_preparations tracks class-teacher preparation/submission
 *    per (exam session, class). ReportCard state machine/snapshots are
 *    untouched; the class-teacher comment lives here because ReportCard
 *    has no comment column.
 *  - class_issues is the class-teacher -> level-admin raise-issue queue.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_id')->constrained('attendances')->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('original_status', 20);
            $table->string('original_remarks')->nullable();
            $table->string('new_status', 20);
            $table->string('new_remarks')->nullable();
            $table->string('reason', 500);
            // pending | approved | rejected | applied (admin direct edit)
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->index(['attendance_id', 'status']);
        });

        Schema::create('result_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_session_id')->constrained('exam_sessions')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            // draft | submitted | returned
            $table->string('status', 20)->default('draft')->index();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->string('return_reason', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // stream_id is nullable, so uniqueness for whole-class rows is
            // enforced in TeacherOpsService (firstOrCreate on the tuple).
            $table->index(['exam_session_id', 'subject_id', 'stream_id']);
        });

        Schema::create('report_card_preparations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_session_id')->constrained('exam_sessions')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            // draft | submitted | returned
            $table->string('status', 20)->default('draft')->index();
            $table->text('class_teacher_comment')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->string('return_reason', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['exam_session_id', 'class_id']);
        });

        Schema::create('class_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
            $table->string('category', 40)->default('general');
            $table->string('title', 200);
            $table->text('description');
            // open | acknowledged | resolved
            $table->string('status', 20)->default('open')->index();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution_note', 500)->nullable();
            $table->timestamps();
            $table->index(['school_level_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_issues');
        Schema::dropIfExists('report_card_preparations');
        Schema::dropIfExists('result_submissions');
        Schema::dropIfExists('attendance_corrections');
    }
};
