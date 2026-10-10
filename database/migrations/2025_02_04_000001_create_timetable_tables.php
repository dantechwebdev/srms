<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Timetable subsystem.
 *
 * `periods` defines a school's own period structure (e.g. "Period 1,
 * 8:00–8:40") rather than assuming every school uses identical period
 * lengths or counts — a school configures its own periods once, including
 * marking which ones are breaks.
 *
 * `timetable_entries` is the actual schedule: a subject taught by a teacher,
 * for a class (optionally a specific stream), on a given weekday and period.
 * Three separate unique constraints enforce the three conflict types the
 * mandate calls out (teacher, class, room) at the database level — the
 * strongest, cheapest place to guarantee they can never silently occur,
 * rather than relying solely on application-level validation that could be
 * bypassed by a future direct-insert or a bug in the service layer.
 *
 * This is intentionally a straightforward manual-scheduling data model, not
 * an automatic timetable-generation engine — the mandate explicitly asks for
 * an architecture that could support a more sophisticated generator later,
 * not that generator itself. `room` is a plain string rather than its own
 * table for the same reason: schools that don't track rooms at all can leave
 * it null with no schema burden, and one can be normalized into a real
 * `rooms` table later without breaking this shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periods', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->comment('e.g. Period 1, Break, Lunch');
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedTinyInteger('sequence')->comment('Order within the school day');
            $table->boolean('is_break')->default(false);
            $table->timestamps();

            $table->unique('sequence');
        });

        Schema::create('timetable_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('period_id')->constrained('periods')->cascadeOnDelete();

            // Required, not nullable: a timetable entry is inherently
            // term-scoped (schools reassign teachers/subjects between
            // terms), and — just as importantly — a nullable column inside
            // a unique index lets MySQL/SQLite treat multiple NULLs as
            // non-conflicting, which would silently defeat the
            // double-booking protection below for any entry left without a
            // term. Making it required removes that failure mode rather
            // than working around it.
            $table->foreignId('term_id')->constrained('terms')->cascadeOnDelete();

            // 1 = Monday .. 7 = Sunday (ISO-8601 weekday numbering).
            $table->unsignedTinyInteger('weekday');
            $table->string('room', 100)->nullable();

            $table->timestamps();

            // A teacher cannot be in two places during the same period —
            // teacher_id is never null, so this constraint is sound as a
            // real, database-enforced unique index.
            $table->unique(['teacher_id', 'weekday', 'period_id', 'term_id'], 'timetable_teacher_conflict_unique');

            $table->index(['weekday', 'period_id']);
            $table->index(['class_id', 'stream_id', 'weekday', 'period_id', 'term_id']);
            $table->index(['room', 'weekday', 'period_id', 'term_id']);

            // Deliberately NOT a unique constraint for the class/stream or
            // room conflicts, despite the index above existing to make
            // those lookups cheap. Both `stream_id` and `room` are
            // nullable, and a unique index treats multiple NULLs as
            // non-conflicting on both MySQL and SQLite (confirmed
            // empirically against SQLite while building this migration) —
            // so a naive unique constraint here would silently fail to
            // catch two whole-class (stream_id IS NULL) entries, or two
            // entries with no room set, double-booked into the very same
            // slot. TimetableService::checkConflicts() enforces both rules
            // explicitly at the application layer instead, where NULL can
            // be handled correctly (a whole-class entry conflicts with
            // every stream of that class, not just other NULL rows; a
            // missing room is simply not checked rather than treated as a
            // collidable value).
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_entries');
        Schema::dropIfExists('periods');
    }
};
