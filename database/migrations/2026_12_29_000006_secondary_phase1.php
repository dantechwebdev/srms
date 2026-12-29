<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Secondary hardening Phase 1 (B foundation + C subjects) — additive.
 *
 * Governing model: ONE Secondary module with Junior (JSS1-3) and Senior
 * (SS1-3) sections. The class teacher of a stream is distinct from
 * subject teachers: class-teacher appointment creates no subject
 * allocation and grants no result entry; subject teachers are allocated
 * per subject/class/stream/session. The subject catalogue is shared once
 * per module and split by section (junior/senior); class availability
 * (class_subjects) gains a stream dimension (null = every stream of the
 * class, set = that stream only — how SS Science/Arts/Commercial
 * combinations are expressed) and a compulsory/elective requirement.
 *
 * Adds: student subject enrollments + change history, workload/history
 * fields on teacher_assignments (periods per week, effective dates, end
 * reason, allocator/ender), and Nigerian biodata fields on students.
 * Nothing existing is dropped; Nursery/Primary rows keep working
 * (stream_id null, requirement backfilled from the catalogue flag).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Class/stream subject availability + compulsory/elective.
        Schema::table('class_subjects', function (Blueprint $t) {
            $t->foreignId('stream_id')->nullable()->after('subject_id')
                ->constrained('streams')->nullOnDelete();
            $t->string('requirement', 20)->default('elective')->index();
            $t->dropUnique(['class_id', 'subject_id']);
            // Null stream rows are unique-enforced in the service layer
            // (NULLs are distinct in MySQL/SQLite unique indexes).
            $t->unique(['class_id', 'subject_id', 'stream_id'], 'class_subject_stream_unique');
            $t->index(['class_id', 'stream_id', 'is_offered'], 'class_subjects_availability_idx');
        });
        // Portable backfill (SQLite/MySQL/Postgres): catalogue-compulsory
        // subjects start as compulsory availability.
        DB::table('class_subjects')
            ->whereIn('subject_id', DB::table('subjects')
                ->where('is_compulsory', true)->select('id'))
            ->update(['requirement' => 'compulsory']);

        // Student subject enrollment: which subjects a student actually
        // takes in a session (SS combinations, JSS electives). One row
        // per student+subject+session; drop/reinstate flips status and
        // is recorded in the changes table + module audit log, so
        // history is never silently rewritten.
        Schema::create('student_subject_enrollments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $t->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $t->foreignId('academic_session_id')->nullable()
                ->constrained('academic_sessions')->nullOnDelete();
            $t->foreignId('term_id')->nullable()->constrained('terms')->nullOnDelete();
            // Requirement snapshot at enrollment time (compulsory|elective).
            $t->string('requirement', 20)->default('elective');
            $t->string('status', 20)->default('active')->index(); // active|dropped|completed
            $t->date('enrolled_on');
            $t->date('dropped_on')->nullable();
            $t->string('drop_reason', 500)->nullable();
            $t->foreignId('enrolled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['student_id', 'subject_id', 'academic_session_id'],
                'student_subject_session_unique');
            $t->index(['class_id', 'stream_id', 'status'], 'student_subject_class_idx');
            $t->index(['school_level_id', 'status'], 'student_subject_level_idx');
        });
        Schema::create('student_subject_enrollment_changes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_subject_enrollment_id')
                ->constrained('student_subject_enrollments')->cascadeOnDelete();
            $t->string('action', 30)->index(); // enrolled|dropped|reinstated|requirement_changed
            $t->json('previous_values')->nullable();
            $t->json('new_values')->nullable();
            $t->string('reason', 500)->nullable();
            $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        // Subject-teacher allocation workload + history. Ending an
        // allocation flips is_active and stamps effective_to/reason —
        // the row (and its entered marks) is preserved.
        Schema::table('teacher_assignments', function (Blueprint $t) {
            $t->unsignedInteger('periods_per_week')->nullable();
            $t->date('effective_from')->nullable();
            $t->date('effective_to')->nullable();
            $t->string('ended_reason', 500)->nullable();
            $t->foreignId('allocated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $t->index(['teacher_id', 'is_active', 'assignment_type'],
                'teacher_assignments_workload_idx');
        });

        // Nigerian student biodata (registration form + CSV parity later).
        Schema::table('students', function (Blueprint $t) {
            $t->string('nationality', 80)->nullable();
            $t->string('state_of_origin', 80)->nullable();
            $t->string('local_government_area', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn(
            ['nationality', 'state_of_origin', 'local_government_area']));
        Schema::table('teacher_assignments', function (Blueprint $t) {
            $t->dropIndex('teacher_assignments_workload_idx');
            $t->dropConstrainedForeignId('ended_by');
            $t->dropConstrainedForeignId('allocated_by');
            $t->dropColumn(['periods_per_week', 'effective_from', 'effective_to', 'ended_reason']);
        });
        Schema::dropIfExists('student_subject_enrollment_changes');
        Schema::dropIfExists('student_subject_enrollments');
        Schema::table('class_subjects', function (Blueprint $t) {
            $t->dropIndex('class_subjects_availability_idx');
            $t->dropUnique('class_subject_stream_unique');
            $t->dropColumn('requirement');
            $t->dropConstrainedForeignId('stream_id');
            $t->unique(['class_id', 'subject_id']);
        });
    }
};
