<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Secondary hardening Phase 3 (F progression, G student portal,
 * H hardening) — additive; Nursery/Primary behaviour preserved.
 *
 * - student_promotions gains the module/session/batch context a
 *   Secondary progression batch needs: owning level, from/to academic
 *   sessions, a batch id grouping one preview→confirm run, the
 *   pathway/combination subject ids assigned on arrival (JSS3→SS1),
 *   and the average the decision was based on. Status is already a
 *   string (Primary Phase A), so transferred/exceptional join the set
 *   without an enum change. History rows are never rewritten.
 * - students gains graduated_at (SS3 completion stamp; status already
 *   carries 'graduated').
 * - calendar_events gains optional class/stream targeting so events
 *   can be audience-scoped like announcements (visibility already
 *   carries admin/teachers/pupils/all/public; 'students' joins as the
 *   Secondary spelling, read as an alias of 'pupils').
 * - Indexes backing the student portal + progression history queries
 *   (published report cards per student, daily attendance summary,
 *   promotion history per level/class).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_promotions', function (Blueprint $t) {
            $t->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
            $t->foreignId('from_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $t->foreignId('to_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $t->string('batch_id', 64)->nullable()->index();
            $t->json('subject_ids')->nullable();
            $t->decimal('average', 6, 2)->nullable();
            $t->index(['school_level_id', 'from_year'], 'promotions_level_year_idx');
            $t->index(['student_id', 'from_session_id'], 'promotions_student_session_idx');
        });

        Schema::table('students', function (Blueprint $t) {
            $t->timestamp('graduated_at')->nullable();
        });

        Schema::table('calendar_events', function (Blueprint $t) {
            $t->foreignId('target_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $t->foreignId('target_stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $t->index(['school_level_id', 'is_published', 'starts_on'], 'calendar_events_portal_idx');
        });

        Schema::table('report_cards', function (Blueprint $t) {
            $t->index(['student_id', 'state', 'published_at'], 'report_cards_student_state_idx');
        });
        Schema::table('announcements', function (Blueprint $t) {
            $t->index(['school_level_id', 'audience', 'is_published'], 'announcements_audience_idx');
        });
    }

    public function down(): void
    {
        Schema::table('announcements', fn (Blueprint $t) => $t->dropIndex('announcements_audience_idx'));
        Schema::table('report_cards', fn (Blueprint $t) => $t->dropIndex('report_cards_student_state_idx'));
        Schema::table('calendar_events', function (Blueprint $t) {
            $t->dropIndex('calendar_events_portal_idx');
            $t->dropConstrainedForeignId('target_stream_id');
            $t->dropConstrainedForeignId('target_class_id');
        });
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn('graduated_at'));
        Schema::table('student_promotions', function (Blueprint $t) {
            $t->dropIndex('promotions_student_session_idx');
            $t->dropIndex('promotions_level_year_idx');
            $t->dropColumn(['batch_id', 'subject_ids', 'average']);
            $t->dropConstrainedForeignId('to_session_id');
            $t->dropConstrainedForeignId('from_session_id');
            $t->dropConstrainedForeignId('school_level_id');
        });
    }
};
