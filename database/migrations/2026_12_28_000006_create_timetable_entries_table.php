<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Secondary timetable (phase 5).
 *
 * One recurring weekly lesson slot for a Secondary (JSS/SSS) class:
 * day of week, period label, start/end time, class, subject, teacher.
 * Column-scoped to the Secondary module via school_level_id +
 * LevelScoped; conflict detection (teacher/class double-booking) is
 * enforced server-side in TimetableService because overlap cannot be
 * expressed as a portable unique index. Forward-only; down() drops
 * only this additive table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetable_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            // 1 = Monday … 6 = Saturday (no Sunday lessons).
            $table->unsignedTinyInteger('day_of_week');
            $table->string('period_label', 40)->nullable();
            $table->time('start_time');
            $table->time('end_time');
            $table->timestamps();

            $table->index(['school_level_id', 'day_of_week', 'start_time'], 'timetable_level_day_idx');
            $table->index(['teacher_id', 'day_of_week'], 'timetable_teacher_day_idx');
            $table->index(['class_id', 'day_of_week'], 'timetable_class_day_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_entries');
    }
};
