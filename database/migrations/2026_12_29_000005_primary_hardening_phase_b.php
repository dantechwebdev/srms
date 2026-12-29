<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SRMS Primary hardening Phase B (additive).
 *
 * Stream dimension for the class-teacher workspace artefacts created in
 * Nursery Phase B (lesson plans, classroom activities/homework,
 * curriculum coverage) plus the weekly class timetable and the
 * attendance register lock, so one stream's teacher/pupils never see or
 * act on another stream's records. Null stream = whole class (Nursery
 * and streamless Primary classes, unchanged). Per-pupil teacher
 * comments on report-card preparation join the Phase A affective map.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['lesson_plans', 'classroom_activities', 'timetable_entries'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'stream_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->foreignId('stream_id')->nullable()->after('class_id')
                        ->constrained('streams')->nullOnDelete();
                    $t->index(['class_id', 'stream_id']);
                });
            }
        }

        if (Schema::hasTable('curriculum_progress') && ! Schema::hasColumn('curriculum_progress', 'stream_id')) {
            Schema::table('curriculum_progress', function (Blueprint $t) {
                $t->foreignId('stream_id')->nullable()->after('class_id')
                    ->constrained('streams')->nullOnDelete();
            });
            // Coverage is per stream now: one row per class/stream/topic.
            // (Null-stream rows are kept unique by the single writer path,
            // updateOrCreate on class+stream+topic; portable partial
            // uniques do not exist on MySQL.)
            Schema::table('curriculum_progress', function (Blueprint $t) {
                $t->dropUnique('curriculum_progress_unique');
                $t->unique(['class_id', 'stream_id', 'curriculum_topic_id'], 'curriculum_progress_stream_unique');
            });
        }

        if (Schema::hasTable('attendance_register_states')
            && ! Schema::hasColumn('attendance_register_states', 'stream_id')) {
            Schema::table('attendance_register_states', function (Blueprint $t) {
                $t->foreignId('stream_id')->nullable()->after('class_id')
                    ->constrained('streams')->nullOnDelete();
            });
            Schema::table('attendance_register_states', function (Blueprint $t) {
                $t->dropUnique('attendance_register_state_unique');
                $t->unique(['class_id', 'stream_id', 'date'], 'attendance_register_stream_unique');
            });
        }

        if (Schema::hasTable('report_card_preparations')
            && ! Schema::hasColumn('report_card_preparations', 'pupil_comments')) {
            Schema::table('report_card_preparations', function (Blueprint $t) {
                $t->json('pupil_comments')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('report_card_preparations')
            && Schema::hasColumn('report_card_preparations', 'pupil_comments')) {
            Schema::table('report_card_preparations', fn (Blueprint $t) => $t->dropColumn('pupil_comments'));
        }
        if (Schema::hasTable('attendance_register_states')
            && Schema::hasColumn('attendance_register_states', 'stream_id')) {
            Schema::table('attendance_register_states', function (Blueprint $t) {
                $t->dropUnique('attendance_register_stream_unique');
                $t->unique(['class_id', 'date'], 'attendance_register_state_unique');
                $t->dropConstrainedForeignId('stream_id');
            });
        }
        if (Schema::hasTable('curriculum_progress')
            && Schema::hasColumn('curriculum_progress', 'stream_id')) {
            Schema::table('curriculum_progress', function (Blueprint $t) {
                $t->dropUnique('curriculum_progress_stream_unique');
                $t->unique(['class_id', 'curriculum_topic_id'], 'curriculum_progress_unique');
                $t->dropConstrainedForeignId('stream_id');
            });
        }
        foreach (['lesson_plans', 'classroom_activities', 'timetable_entries'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'stream_id')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropConstrainedForeignId('stream_id'));
            }
        }
    }
};
