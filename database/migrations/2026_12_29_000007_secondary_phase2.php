<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Secondary hardening Phase 2 (D teacher operations + E assessment/results)
 * — additive; Nursery/Primary behaviour preserved.
 *
 * - attendances gains a register dimension: the existing daily/class
 *   register (register_type=daily, register_key=daily, the default for
 *   every existing row) plus Secondary subject-period registers
 *   (register_type=subject_period, subject + period label). The old
 *   one-row-per-student-per-day unique becomes one row per student per
 *   day per register_key, so duplicate daily entries stay impossible
 *   while a student can also appear in each subject period that day.
 * - assessment_components gains `kind` (ca|test|assignment|practical|
 *   exam|other) so Secondary CA/test/assignment/practical/exam weighting
 *   is explicit data, not inferred from the code string. Existing rows
 *   are backfilled from their code.
 * - result_submissions gains lifecycle timestamps for the full
 *   draft/submitted/under_review/approved/published/locked/returned
 *   lifecycle, plus an append-only result_submission_events audit
 *   (previous/new status, actor, reason) for return/reopen and
 *   post-publication correction trails.
 * - report_card_preparations gains stream_id (a Secondary class teacher
 *   prepares remarks for their own stream) and promotion_decisions
 *   (per-student promotion status recorded by the class teacher/admin).
 *   The unique becomes (exam_session, class, stream); null-stream rows
 *   (Nursery/Primary/legacy) keep service-enforced uniqueness.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $t) {
            $t->string('register_type', 20)->default('daily')->index();
            $t->string('register_key', 80)->default('daily');
            $t->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $t->string('period_label', 60)->nullable();
            $t->dropUnique('attendance_student_date_unique');
            $t->unique(['student_id', 'date', 'register_key'], 'attendance_student_date_register_unique');
            $t->index(['class_id', 'stream_id', 'register_type', 'date'], 'attendance_register_idx');
            $t->index(['subject_id', 'date'], 'attendance_subject_date_idx');
        });

        Schema::table('assessment_components', function (Blueprint $t) {
            $t->string('kind', 20)->default('other')->index();
        });
        // Portable backfill from existing codes (Nursery/Primary rows).
        foreach ([
            'exam' => ['%exam%', '%end_of_term%', '%end-of-term%'],
            'test' => ['%test%', '%midterm%'],
            'assignment' => ['%assign%', '%homework%'],
            'practical' => ['%practical%', '%lab%'],
            'ca' => ['%classwork%', '%ca%', '%continuous%'],
        ] as $kind => $patterns) {
            foreach ($patterns as $pattern) {
                DB::table('assessment_components')
                    ->where('kind', 'other')
                    ->where('code', 'like', $pattern)
                    ->update(['kind' => $kind]);
            }
        }

        Schema::table('result_submissions', function (Blueprint $t) {
            $t->timestamp('under_review_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamp('locked_at')->nullable();
            $t->timestamp('reopened_at')->nullable();
            $t->string('reopen_reason', 500)->nullable();
        });
        Schema::create('result_submission_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('result_submission_id')->constrained('result_submissions')->cascadeOnDelete();
            $t->string('previous_status', 20)->nullable();
            $t->string('new_status', 20)->index();
            $t->string('reason', 500)->nullable();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['result_submission_id', 'created_at'], 'result_submission_events_idx');
        });

        Schema::table('report_card_preparations', function (Blueprint $t) {
            $t->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $t->json('promotion_decisions')->nullable();
            $t->dropUnique(['exam_session_id', 'class_id']);
            $t->unique(['exam_session_id', 'class_id', 'stream_id'], 'report_prep_session_class_stream_unique');
        });
    }

    public function down(): void
    {
        Schema::table('report_card_preparations', function (Blueprint $t) {
            $t->dropUnique('report_prep_session_class_stream_unique');
            $t->dropColumn('promotion_decisions');
            $t->dropConstrainedForeignId('stream_id');
            $t->unique(['exam_session_id', 'class_id']);
        });
        Schema::dropIfExists('result_submission_events');
        Schema::table('result_submissions', fn (Blueprint $t) => $t->dropColumn(
            ['under_review_at', 'published_at', 'locked_at', 'reopened_at', 'reopen_reason']));
        Schema::table('assessment_components', fn (Blueprint $t) => $t->dropColumn('kind'));
        Schema::table('attendances', function (Blueprint $t) {
            $t->dropIndex('attendance_subject_date_idx');
            $t->dropIndex('attendance_register_idx');
            $t->dropUnique('attendance_student_date_register_unique');
            $t->dropColumn(['register_type', 'register_key', 'period_label']);
            $t->dropConstrainedForeignId('subject_id');
            $t->unique(['student_id', 'date'], 'attendance_student_date_unique');
        });
    }
};
