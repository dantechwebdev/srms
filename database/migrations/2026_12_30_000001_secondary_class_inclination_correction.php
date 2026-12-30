<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Secondary architecture correction (2026-12-30) — Reginald's model
 * overrides the SS subject-combination model.
 *
 * A class is the academic placement unit: class name (JSS1–JSS3 /
 * SS1–SS3) + arm (A/B/C/D or custom, e.g. Gold) + inclination
 * (Science/Arts/Commercial/General or a custom, admin-configured
 * name). The existing stream record is that placement unit — this
 * migration adds `arm` + `inclination` to `streams` instead of
 * creating a parallel class system. Nursery/Primary streams keep
 * both null and behave exactly as before.
 *
 * Subjects belong to the central catalogue with a section (JSS/SSS)
 * and now an optional inclination: a subject tagged "Science" (or
 * "General", meaning every inclination) is inherited by every class
 * of that inclination/section; explicit class_subjects rows remain
 * the per-class curriculum override (compulsory/optional, offered,
 * report order, max/pass, scheme of work). Students never select
 * subjects: their subjects are derived from their class.
 *
 * Per-student subject selection is removed: the
 * student_subject_enrollments(+changes) tables are copied verbatim
 * into archived_* tables (plain ids, no foreign keys, so the archive
 * survives later deletions) and then dropped. Historical results in
 * `results` / report-card snapshots are untouched.
 *
 * Portable across SQLite / MySQL / Postgres: no driver-specific SQL,
 * row copies are chunked in PHP. Run after 2026_12_29_000008.
 */
return new class extends Migration
{
    private const KNOWN_INCLINATIONS = ['science', 'arts', 'commercial', 'general'];

    public function up(): void
    {
        if (! Schema::hasColumn('streams', 'arm')) {
            Schema::table('streams', function (Blueprint $t) {
                $t->string('arm', 50)->nullable();
                $t->string('inclination', 50)->nullable();
                $t->index(['class_id', 'inclination'], 'streams_class_inclination_idx');
            });
        }
        if (! Schema::hasColumn('subjects', 'inclination')) {
            Schema::table('subjects', function (Blueprint $t) {
                $t->string('inclination', 50)->nullable()->index();
            });
        }

        $this->backfillStreamIdentity();

        // Requirement vocabulary: compulsory | optional (was elective).
        if (Schema::hasColumn('class_subjects', 'requirement')) {
            DB::table('class_subjects')->where('requirement', 'elective')
                ->update(['requirement' => 'optional']);
        }

        $this->archiveAndDropEnrollments();
    }

    public function down(): void
    {
        $this->restoreEnrollments();

        if (Schema::hasColumn('class_subjects', 'requirement')) {
            DB::table('class_subjects')->where('requirement', 'optional')
                ->update(['requirement' => 'elective']);
        }
        if (Schema::hasColumn('subjects', 'inclination')) {
            Schema::table('subjects', function (Blueprint $t) {
                $t->dropIndex(['inclination']);
                $t->dropColumn('inclination');
            });
        }
        if (Schema::hasColumn('streams', 'arm')) {
            Schema::table('streams', function (Blueprint $t) {
                $t->dropIndex('streams_class_inclination_idx');
                $t->dropColumn(['arm', 'inclination']);
            });
        }
    }

    /**
     * Derive arm/inclination for existing Secondary streams from their
     * display name: "Science" => inclination Science, no arm;
     * "JSS1A"/"A" => arm A, inclination General (junior default);
     * anything else keeps its name as the arm with General for junior
     * classes and no inclination for senior (admin sets it in the hub;
     * the display name is never rewritten).
     */
    private function backfillStreamIdentity(): void
    {
        $classes = DB::table('school_classes')
            ->join('school_levels', 'school_levels.id', '=', 'school_classes.school_level_id')
            ->where('school_levels.code', 'secondary')
            ->get(['school_classes.id', 'school_classes.name', 'school_classes.section'])
            ->keyBy('id');
        if ($classes->isEmpty()) {
            return;
        }
        DB::table('streams')->whereIn('class_id', $classes->keys()->all())
            ->orderBy('id')->chunkById(200, function ($streams) use ($classes) {
                foreach ($streams as $stream) {
                    if ($stream->arm !== null || $stream->inclination !== null) {
                        continue;
                    }
                    $class = $classes[$stream->class_id];
                    $name = trim((string) $stream->name);
                    $lower = strtolower($name);
                    $arm = null;
                    $inclination = null;
                    if (in_array($lower, self::KNOWN_INCLINATIONS, true)) {
                        $inclination = ucfirst($lower);
                    } elseif (preg_match('/^'.preg_quote(strtoupper($class->name), '/').'\s*([A-Za-z].*)$/', strtoupper($name), $m)) {
                        $arm = trim($m[1]);
                        $inclination = $class->section === 'junior' ? 'General' : null;
                    } elseif (preg_match('/^(science|arts|commercial|general)\s+(.+)$/i', $name, $m)) {
                        $inclination = ucfirst(strtolower($m[1]));
                        $arm = trim($m[2]);
                    } else {
                        $arm = $name;
                        $inclination = $class->section === 'junior' ? 'General' : null;
                    }
                    DB::table('streams')->where('id', $stream->id)->update([
                        'arm' => $arm, 'inclination' => $inclination,
                    ]);
                }
            });
    }

    private function archiveAndDropEnrollments(): void
    {
        if (Schema::hasTable('student_subject_enrollments')
            && ! Schema::hasTable('archived_student_subject_enrollments')) {
            Schema::create('archived_student_subject_enrollments', function (Blueprint $t) {
                $t->unsignedBigInteger('id')->primary();
                $t->unsignedBigInteger('school_level_id')->nullable();
                $t->unsignedBigInteger('student_id')->nullable()->index();
                $t->unsignedBigInteger('subject_id')->nullable();
                $t->unsignedBigInteger('class_id')->nullable();
                $t->unsignedBigInteger('stream_id')->nullable();
                $t->unsignedBigInteger('academic_session_id')->nullable();
                $t->unsignedBigInteger('term_id')->nullable();
                $t->string('requirement', 20)->nullable();
                $t->string('status', 20)->nullable();
                $t->date('enrolled_on')->nullable();
                $t->date('dropped_on')->nullable();
                $t->string('drop_reason', 500)->nullable();
                $t->unsignedBigInteger('enrolled_by')->nullable();
                $t->timestamps();
                $t->timestamp('archived_at')->nullable();
            });
            DB::table('student_subject_enrollments')->orderBy('id')
                ->chunkById(500, function ($rows) {
                    DB::table('archived_student_subject_enrollments')->insert(
                        $rows->map(fn ($r) => array_merge((array) $r, [
                            'archived_at' => now(),
                        ]))->all());
                });
        }
        if (Schema::hasTable('student_subject_enrollment_changes')
            && ! Schema::hasTable('archived_student_subject_enrollment_changes')) {
            Schema::create('archived_student_subject_enrollment_changes', function (Blueprint $t) {
                $t->unsignedBigInteger('id')->primary();
                $t->unsignedBigInteger('student_subject_enrollment_id')->nullable()->index();
                $t->string('action', 30)->nullable();
                $t->json('previous_values')->nullable();
                $t->json('new_values')->nullable();
                $t->string('reason', 500)->nullable();
                $t->unsignedBigInteger('changed_by')->nullable();
                $t->timestamps();
                $t->timestamp('archived_at')->nullable();
            });
            DB::table('student_subject_enrollment_changes')->orderBy('id')
                ->chunkById(500, function ($rows) {
                    DB::table('archived_student_subject_enrollment_changes')->insert(
                        $rows->map(fn ($r) => array_merge((array) $r, [
                            'archived_at' => now(),
                        ]))->all());
                });
        }
        Schema::dropIfExists('student_subject_enrollment_changes');
        Schema::dropIfExists('student_subject_enrollments');
    }

    /** Rollback: recreate the Phase 1 tables from the archive copies. */
    private function restoreEnrollments(): void
    {
        if (! Schema::hasTable('student_subject_enrollments')) {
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
                $t->string('requirement', 20)->default('elective');
                $t->string('status', 20)->default('active')->index();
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
            if (Schema::hasTable('archived_student_subject_enrollments')) {
                DB::table('archived_student_subject_enrollments')->orderBy('id')
                    ->chunkById(500, function ($rows) {
                        DB::table('student_subject_enrollments')->insert(
                            $rows->map(function ($r) {
                                $row = (array) $r;
                                unset($row['archived_at']);

                                return $row;
                            })->all());
                    });
            }
        }
        if (! Schema::hasTable('student_subject_enrollment_changes')) {
            Schema::create('student_subject_enrollment_changes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('student_subject_enrollment_id')
                    ->constrained('student_subject_enrollments')->cascadeOnDelete();
                $t->string('action', 30)->index();
                $t->json('previous_values')->nullable();
                $t->json('new_values')->nullable();
                $t->string('reason', 500)->nullable();
                $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
            });
            if (Schema::hasTable('archived_student_subject_enrollment_changes')) {
                DB::table('archived_student_subject_enrollment_changes')->orderBy('id')
                    ->chunkById(500, function ($rows) {
                        DB::table('student_subject_enrollment_changes')->insert(
                            $rows->map(function ($r) {
                                $row = (array) $r;
                                unset($row['archived_at']);

                                return $row;
                            })->all());
                    });
            }
        }
        Schema::dropIfExists('archived_student_subject_enrollment_changes');
        Schema::dropIfExists('archived_student_subject_enrollments');
    }
};
