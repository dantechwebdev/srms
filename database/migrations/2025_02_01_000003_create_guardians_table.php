<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Proper parent/guardian domain model.
 *
 * The original SRMS stored a guardian only as plain-text fields directly on
 * `students` (guardian_name, guardian_phone, guardian_email,
 * guardian_relationship) — there was no linked account, and the CMS
 * `announcements.audience` enum already offered a 'parents' option that no
 * parent could ever actually receive, since no parent login existed.
 *
 * This migration adds:
 *  - `guardians`: a real record, optionally linked to a `users` account
 *    (role = 'parent') so a guardian can log in.
 *  - `student_guardian`: a many-to-many pivot, because a student may have
 *    more than one guardian (mother, father, other relative) and a guardian
 *    may have more than one child at the school — both are common in
 *    practice and neither was representable before.
 *
 * The plain-text guardian_* columns on `students` are left in place rather
 * than dropped: existing rows, the existing Student model, and existing
 * report-card snapshots all read from them today. They become a
 * denormalized "primary guardian contact" convenience field, kept in sync
 * from the primary `student_guardian` row by the service layer, rather than
 * a competing source of truth.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Existing MySQL/MariaDB databases created before the parent role
        // existed still have users.role as ENUM('admin','teacher','student');
        // widen it in place. Fresh installs already get the four-value enum
        // from the users table migration itself, so this is a no-op for them.
        //
        // This is deliberately MySQL-only. SQLite implements enum() as a
        // CHECK constraint that cannot be altered in place — verified
        // empirically: inserting an unlisted value fails with "CHECK
        // constraint failed". That is why the fix for SQLite (the test
        // database) lives in the original users migration rather than being
        // attempted here.
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            \Illuminate\Support\Facades\DB::statement(
                "ALTER TABLE users MODIFY role ENUM('admin','teacher','student','parent') NOT NULL"
            );
        }

        Schema::create('guardians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('phone', 20);
            $table->string('email', 255)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('occupation', 150)->nullable();
            $table->string('national_id', 20)->nullable();
            $table->string('photo_path')->nullable();

            $table->softDeletes();
            $table->timestamps();

            $table->index(['last_name', 'first_name']);
        });

        Schema::create('student_guardian', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->cascadeOnDelete();
            $table->string('relationship', 50)->comment('e.g. Mother, Father, Uncle, Guardian');
            $table->boolean('is_primary')->default(false)
                  ->comment('The primary contact guardian for this student');
            $table->boolean('is_emergency_contact')->default(false);
            $table->boolean('can_pick_up')->default(true)
                  ->comment('Authorized to collect the student from school');
            $table->timestamps();

            $table->unique(['student_id', 'guardian_id'], 'student_guardian_unique');
            $table->index(['student_id', 'is_primary']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_guardian');
        Schema::dropIfExists('guardians');
        // users.role is intentionally not narrowed back: the users table
        // migration now defines 'parent', and shrinking the enum would break
        // any existing parent accounts.
    }
};
