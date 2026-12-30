<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Level-module architecture (2026-12-28 correction).
 *
 * One application / one school database, but Nursery, Primary and
 * Secondary are independently initialized and administered modules.
 * One administrator registration = exactly one level. There is no
 * central Super Admin selecting levels or distributing authority.
 *
 * Data handling (forward-only, nothing deleted):
 *  - Existing Level Admins map directly to their module; a level with
 *    an existing Level Admin is marked initialized/active.
 *  - The old "one user per level" unique index is dropped: multiple
 *    administrators (and teachers/learners) may belong to one module.
 *  - Legacy `admin` (Super Admin) accounts are DEACTIVATED, not
 *    silently converted into another unrestricted role. An operator
 *    assigns such an account to exactly one level with
 *    `php artisan srms:assign-legacy-admin {email-or-id} {level-code}`,
 *    which converts it to that module's administrator, or the person
 *    registers/provisions a fresh module account instead.
 *  - Teacher/session/term/admission/fee/document/announcement/grading
 *    records gain a level column. Backfills use the record's own
 *    relations first (admission -> intended class, teacher -> user /
 *    single eligibility / single class level). Remaining unassigned
 *    legacy rows are assigned to the single initialized module when
 *    exactly one exists (the common one-level school); otherwise they
 *    stay null (legacy school-wide calendar/grading remains readable,
 *    other unassigned rows need operator assignment) rather than being
 *    guessed into a module.
 *  - Parent accounts are untouched: still no parent portal, guardians
 *    remain contact records.
 */
return new class extends Migration
{
    /** Tables gaining a direct school_level_id column. */
    private array $levelTables = [
        'teachers', 'academic_sessions', 'terms', 'admissions',
        'fee_categories', 'expense_categories', 'expenses',
        'announcements', 'documents', 'grading_scales',
    ];

    public function up(): void
    {
        Schema::table('school_levels', function (Blueprint $table) {
            $table->timestamp('initialized_at')->nullable();
            $table->foreignId('initialized_by')->nullable()
                ->constrained('users')->nullOnDelete();
        });

        // Multiple administrators/teachers/learners per module.
        try {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_one_level_admin_per_level_unique');
            });
        } catch (Throwable) {
            // Index already absent on this installation.
        }

        foreach ($this->levelTables as $table) {
            if (! Schema::hasColumn($table, 'school_level_id')) {
                Schema::table($table, function (Blueprint $blueprint) use ($table) {
                    // Declare the column/index and FK separately. Chaining
                    // index() after constrained() can compile an invalid
                    // MySQL FK name ("1") and collide across tables.
                    $blueprint->unsignedBigInteger('school_level_id')->nullable();
                    $blueprint->index('school_level_id', $table.'_school_level_id_index');
                    $blueprint->foreign('school_level_id', $table.'_school_level_id_foreign')
                        ->references('id')->on('school_levels')->restrictOnDelete();
                });
            }
        }

        // Names that were globally unique become unique per module, so
        // Primary and Secondary can each have a "2026/2027" session and
        // a "Tuition" fee category.
        foreach (['academic_sessions', 'fee_categories', 'expense_categories'] as $table) {
            try {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropUnique(['name']);
                });
            } catch (Throwable) {
                // Already scoped on this installation.
            }
            Schema::table($table, function (Blueprint $blueprint) use ($table) {
                $blueprint->unique(['school_level_id', 'name'], $table.'_level_name_unique');
            });
        }

        $now = now();

        // Existing Level Admins => their module is initialized.
        $adminLevelIds = DB::table('users')
            ->where('role', 'level_admin')
            ->whereNotNull('school_level_id')
            ->distinct()->pluck('school_level_id');

        foreach ($adminLevelIds as $levelId) {
            $firstAdmin = DB::table('users')
                ->where('role', 'level_admin')
                ->where('school_level_id', $levelId)
                ->orderBy('id')->value('id');
            DB::table('school_levels')->where('id', $levelId)->update([
                'is_active' => true,
                'initialized_at' => $now,
                'initialized_by' => $firstAdmin,
                'updated_at' => $now,
            ]);
        }

        // Relation-based backfills.
        DB::statement(
            'UPDATE admissions SET school_level_id = ('
            .'SELECT school_level_id FROM school_classes '
            .'WHERE school_classes.id = admissions.intended_class_id) '
            .'WHERE school_level_id IS NULL AND intended_class_id IS NOT NULL'
        );
        DB::statement(
            'UPDATE teachers SET school_level_id = ('
            .'SELECT school_level_id FROM users WHERE users.id = teachers.user_id) '
            .'WHERE school_level_id IS NULL AND user_id IS NOT NULL'
        );
        // Teacher with eligibility in exactly one level.
        foreach (DB::table('teachers')->whereNull('school_level_id')->pluck('id') as $teacherId) {
            $levels = DB::table('teacher_level_eligibilities')
                ->where('teacher_id', $teacherId)
                ->distinct()->pluck('school_level_id');
            if ($levels->count() === 1) {
                DB::table('teachers')->where('id', $teacherId)
                    ->update(['school_level_id' => $levels->first()]);
            }
        }
        // Terms inherit their session's level once sessions are assigned.
        // (Done again after the single-module sweep below.)

        // Single initialized module: legacy unassigned rows belong to it.
        if ($adminLevelIds->count() === 1) {
            $only = (int) $adminLevelIds->first();
            foreach (array_merge($this->levelTables, ['students', 'school_classes', 'subjects']) as $table) {
                DB::table($table)->whereNull('school_level_id')
                    ->update(['school_level_id' => $only]);
            }
        }

        DB::statement(
            'UPDATE terms SET school_level_id = ('
            .'SELECT school_level_id FROM academic_sessions '
            .'WHERE academic_sessions.id = terms.academic_session_id) '
            .'WHERE school_level_id IS NULL'
        );

        // Learner/teacher user accounts carry their module too.
        DB::statement(
            'UPDATE users SET school_level_id = ('
            .'SELECT school_level_id FROM students WHERE students.user_id = users.id) '
            ."WHERE school_level_id IS NULL AND role = 'student'"
        );
        DB::statement(
            'UPDATE users SET school_level_id = ('
            .'SELECT school_level_id FROM teachers WHERE teachers.user_id = users.id) '
            ."WHERE school_level_id IS NULL AND role = 'teacher'"
        );

        // Legacy Super Admin: deactivated, never silently converted.
        DB::table('users')->where('role', 'admin')->update([
            'is_active' => false,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        // Forward-only architecture change: rolling back would resurrect
        // the central Super Admin model. Only the additive columns are
        // dropped; account deactivation/backfills are not reversed.
        foreach ($this->levelTables as $table) {
            if (Schema::hasColumn($table, 'school_level_id')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropForeign(['school_level_id']);
                    $blueprint->dropColumn('school_level_id');
                });
            }
        }

        Schema::table('school_levels', function (Blueprint $table) {
            $table->dropForeign(['initialized_by']);
            $table->dropColumn(['initialized_at', 'initialized_by']);
        });
    }
};
