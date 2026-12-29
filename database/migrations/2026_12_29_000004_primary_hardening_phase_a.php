<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Primary hardening Phase A — additive foundation.
 *
 * Governing correction: Primary has ONE class teacher per stream who
 * teaches ALL subjects configured for that stream. There is no
 * subject-teacher allocation in Primary; `teacher_subjects` is
 * Secondary-only from here on (enforced in services/controllers, the
 * table itself is shared and stays).
 *
 * This migration adds: stream dimension on class-teacher assignment +
 * allocation history, per-class subject configuration on class_subjects
 * (offered/report order/max/pass/scheme), curriculum class scope +
 * subtopics, teacher/pupil lifecycle status growth (enum -> string),
 * result score states (scored/absent/exempt/not_applicable/missing),
 * exam timetable entries, announcement stream targeting, affective
 * ratings on report-card preparations, and actor-role/previous/new
 * values on the module audit log. Nothing existing is dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        // One class teacher per stream: teacher_classes gains the stream
        // dimension (null = whole class / class has no arms).
        Schema::table('teacher_classes', function (Blueprint $t) {
            $t->foreignId('stream_id')->nullable()->after('class_id')
                ->constrained('streams')->nullOnDelete();
            $t->dropUnique(['teacher_id', 'class_id']);
            $t->unique(['teacher_id', 'class_id', 'stream_id'], 'teacher_class_stream_unique');
            $t->index(['class_id', 'stream_id', 'is_class_teacher'], 'teacher_classes_stream_idx');
        });
        Schema::table('teacher_class_allocations', function (Blueprint $t) {
            $t->foreignId('stream_id')->nullable()->after('class_id')
                ->constrained('streams')->nullOnDelete();
        });

        // Per-class subject configuration. The catalogue (subjects) is
        // shared once per module; how a subject runs in a class lives here.
        Schema::table('class_subjects', function (Blueprint $t) {
            $t->boolean('is_offered')->default(true)->index();
            $t->unsignedInteger('report_order')->default(0);
            $t->decimal('max_score', 6, 2)->nullable();   // null = subject max_mark
            $t->decimal('pass_mark', 6, 2)->nullable();   // null = subject pass_mark
            $t->text('scheme_of_work')->nullable();
        });

        // Curriculum: class-specific topics + subtopics (parent topic).
        // Term allocation is the existing term_id + sequence.
        Schema::table('curriculum_topics', function (Blueprint $t) {
            $t->foreignId('class_id')->nullable()->after('subject_id')
                ->constrained('school_classes')->nullOnDelete();
            $t->foreignId('parent_id')->nullable()->after('class_id')
                ->constrained('curriculum_topics')->nullOnDelete();
            $t->index(['class_id', 'subject_id', 'sequence'], 'curriculum_class_idx');
        });

        // Teacher lifecycle: active/inactive/suspended/leave/transferred/
        // resigned (+ legacy on_leave/retired). Enum -> string so the set
        // can grow without enum surgery; validation in TeacherStatus.
        Schema::table('teachers', function (Blueprint $t) {
            $t->string('status', 30)->default('active')->change();
            $t->string('status_reason', 500)->nullable();
            $t->timestamp('status_changed_at')->nullable();
        });
        // Pupil lifecycle: applicant/admitted/active/suspended/withdrawn/
        // transferred/graduated/archived (+ legacy pending/inactive).
        // students.status is already a string (Nursery Phase A).
        Schema::table('students', function (Blueprint $t) {
            $t->string('status_reason', 500)->nullable();
            $t->timestamp('status_changed_at')->nullable();
        });

        // Score states: a genuine zero is 'scored' with score 0; absent,
        // exempt and not_applicable carry no score and are excluded from
        // totals/averages; 'missing' rows (score null) block submission.
        Schema::table('results', function (Blueprint $t) {
            $t->string('score_state', 20)->default('scored')->index();
        });
        DB::table('results')->where('is_absent', true)->update(['score_state' => 'absent']);
        DB::table('results')->where('is_absent', false)->whereNull('score')
            ->update(['score_state' => 'missing']);

        // Exam timetable with conflict detection in the service layer
        // (same class/stream, venue, or invigilator overlapping in time).
        Schema::create('exam_timetable_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->foreignId('exam_session_id')->nullable()->constrained('exam_sessions')->nullOnDelete();
            $t->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $t->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $t->date('exam_date');
            $t->time('starts_at');
            $t->time('ends_at');
            $t->string('venue', 120)->nullable();
            $t->foreignId('invigilator_teacher_id')->nullable()
                ->constrained('teachers')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['school_level_id', 'exam_date']);
            $t->index(['class_id', 'exam_date']);
        });

        // Announcements: stream targeting joins class targeting.
        Schema::table('announcements', function (Blueprint $t) {
            $t->foreignId('target_stream_id')->nullable()->after('target_class_id')
                ->constrained('streams')->nullOnDelete();
        });

        // Affective-domain ratings captured with report-card preparation
        // (JSON map trait => rating), frozen into the snapshot.
        Schema::table('report_card_preparations', function (Blueprint $t) {
            $t->json('affective_ratings')->nullable();
        });

        // Audit: who (actor + role), what, which record, IP, prev/new.
        Schema::table('module_audit_logs', function (Blueprint $t) {
            $t->string('actor_role', 30)->nullable();
            $t->json('previous_values')->nullable();
            $t->json('new_values')->nullable();
        });

        // One active enrollment per pupil per session is enforced in the
        // service layer (partial uniques are not portable to MySQL);
        // this index backs the check.
        Schema::table('enrollments', function (Blueprint $t) {
            // Enum -> string: suspended/archived/conditional join the set.
            $t->string('status', 30)->default('active')->change();
            $t->index(['student_id', 'academic_session_id', 'status'], 'enrollments_active_idx');
            $t->string('ended_reason', 500)->nullable();
        });
        Schema::table('student_promotions', function (Blueprint $t) {
            // Enum -> string: conditional promotion joins the set.
            $t->string('status', 30)->default('promoted')->change();
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $t) {
            $t->dropIndex('enrollments_active_idx');
            $t->dropColumn('ended_reason');
        });
        Schema::table('module_audit_logs', fn (Blueprint $t) => $t->dropColumn(
            ['actor_role', 'previous_values', 'new_values']));
        Schema::table('report_card_preparations', fn (Blueprint $t) => $t->dropColumn('affective_ratings'));
        Schema::table('announcements', fn (Blueprint $t) => $t->dropConstrainedForeignId('target_stream_id'));
        Schema::dropIfExists('exam_timetable_entries');
        Schema::table('results', fn (Blueprint $t) => $t->dropColumn('score_state'));
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn(['status_reason', 'status_changed_at']));
        Schema::table('teachers', fn (Blueprint $t) => $t->dropColumn(['status_reason', 'status_changed_at']));
        Schema::table('curriculum_topics', function (Blueprint $t) {
            $t->dropIndex('curriculum_class_idx');
            $t->dropConstrainedForeignId('parent_id');
            $t->dropConstrainedForeignId('class_id');
        });
        Schema::table('class_subjects', fn (Blueprint $t) => $t->dropColumn(
            ['is_offered', 'report_order', 'max_score', 'pass_mark', 'scheme_of_work']));
        Schema::table('teacher_class_allocations', fn (Blueprint $t) => $t->dropConstrainedForeignId('stream_id'));
        Schema::table('teacher_classes', function (Blueprint $t) {
            $t->dropIndex('teacher_classes_stream_idx');
            $t->dropUnique('teacher_class_stream_unique');
            $t->dropConstrainedForeignId('stream_id');
            $t->unique(['teacher_id', 'class_id']);
        });
    }
};
