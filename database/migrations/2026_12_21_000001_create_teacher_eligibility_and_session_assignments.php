<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_level_eligibilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $table->string('section', 24)->default('general');
            $table->timestamps();
            $table->unique(['teacher_id', 'school_level_id', 'section'], 'teacher_level_eligibility_unique');
            $table->index(['school_level_id', 'section']);
        });

        Schema::create('teacher_subject_eligibilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['teacher_id', 'subject_id'], 'teacher_subject_eligibility_unique');
        });

        Schema::create('teacher_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_session_id')->constrained('academic_sessions')->restrictOnDelete();
            $table->foreignId('term_id')->nullable()->constrained('terms')->nullOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->restrictOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->restrictOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->restrictOnDelete();
            $table->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
            $table->string('assignment_type', 24)->default('subject');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['academic_session_id', 'class_id', 'teacher_id'], 'teacher_assignment_session_class_idx');
            $table->index(['teacher_id', 'academic_session_id', 'term_id'], 'teacher_assignment_teacher_period_idx');
        });

        // Backfill persistent eligibility from existing allocations. Existing
        // assignments are evidence of eligibility; do not create historical
        // session assignments because their original session may be unknown.
        if (Schema::hasTable('teacher_classes')) {
            $rows = DB::table('teacher_classes')
                ->join('school_classes', 'school_classes.id', '=', 'teacher_classes.class_id')
                ->whereNotNull('school_classes.school_level_id')
                ->select('teacher_classes.teacher_id', 'school_classes.school_level_id', 'school_classes.section')
                ->distinct()
                ->get();

            foreach ($rows as $row) {
                DB::table('teacher_level_eligibilities')->updateOrInsert(
                    [
                        'teacher_id' => $row->teacher_id,
                        'school_level_id' => $row->school_level_id,
                        'section' => $row->section ?: 'general',
                    ],
                    ['created_at' => now(), 'updated_at' => now()]
                );
            }
        }

        if (Schema::hasTable('teacher_subjects')) {
            $rows = DB::table('teacher_subjects')
                ->join('subjects', 'subjects.id', '=', 'teacher_subjects.subject_id')
                ->select('teacher_subjects.teacher_id', 'subjects.id as subject_id')
                ->distinct()
                ->get();

            foreach ($rows as $row) {
                DB::table('teacher_subject_eligibilities')->updateOrInsert(
                    ['teacher_id' => $row->teacher_id, 'subject_id' => $row->subject_id],
                    ['created_at' => now(), 'updated_at' => now()]
                );
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_assignments');
        Schema::dropIfExists('teacher_subject_eligibilities');
        Schema::dropIfExists('teacher_level_eligibilities');
    }
};
