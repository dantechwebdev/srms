<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nursery hardening Phase B — additive teacher/pupil workspace tables.
 *
 * Lesson plans, per-class curriculum coverage, classroom activities/
 * homework, component-level result scores, pupil-record correction
 * requests, attendance register lock/reopen state, and a developmental
 * rating on observations. Nothing existing is dropped or rewritten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $t->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $t->foreignId('curriculum_topic_id')->nullable()->constrained('curriculum_topics')->nullOnDelete();
            $t->foreignId('term_id')->nullable()->constrained('terms')->nullOnDelete();
            $t->string('topic', 200);
            $t->text('objectives')->nullable();
            $t->text('materials')->nullable();
            $t->text('activities')->nullable();
            $t->date('planned_on');
            $t->text('notes')->nullable();
            // planned|completed|partial|postponed
            $t->string('completion_status', 20)->default('planned')->index();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->index(['class_id', 'planned_on']);
        });

        Schema::create('curriculum_progress', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $t->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $t->foreignId('curriculum_topic_id')->constrained('curriculum_topics')->cascadeOnDelete();
            // not_started|taught|partial|postponed
            $t->string('status', 20)->default('not_started')->index();
            $t->text('notes')->nullable();
            $t->date('taught_on')->nullable();
            $t->timestamps();
            $t->unique(['class_id', 'curriculum_topic_id'], 'curriculum_progress_unique');
        });

        Schema::create('classroom_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $t->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            // activity|homework
            $t->string('kind', 20)->default('homework')->index();
            $t->string('title', 200);
            $t->text('instructions');
            $t->date('assigned_on');
            $t->date('due_on')->nullable();
            $t->string('attachment_path')->nullable();
            $t->string('attachment_name')->nullable();
            $t->timestamps();
            $t->index(['class_id', 'assigned_on']);
        });

        Schema::create('result_component_scores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
            $t->foreignId('result_id')->constrained('results')->cascadeOnDelete();
            $t->foreignId('assessment_component_id')->constrained('assessment_components')->cascadeOnDelete();
            $t->decimal('score', 6, 2)->nullable();
            $t->string('rating', 40)->nullable();
            $t->timestamps();
            $t->unique(['result_id', 'assessment_component_id'], 'result_component_unique');
        });

        Schema::create('pupil_correction_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $t->string('field', 40);
            $t->string('current_value')->nullable();
            $t->string('requested_value', 500);
            $t->string('reason', 500);
            // pending|approved|rejected
            $t->string('status', 20)->default('pending')->index();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 500)->nullable();
            $t->timestamps();
            $t->index(['student_id', 'status']);
        });

        Schema::create('attendance_register_states', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
            $t->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $t->date('date');
            // open|locked (locked = admin-closed; teacher edits refused
            // until an admin reopens the day)
            $t->string('status', 20)->default('open')->index();
            $t->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('locked_at')->nullable();
            $t->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reopened_at')->nullable();
            $t->string('reason', 500)->nullable();
            $t->timestamps();
            $t->unique(['class_id', 'date'], 'attendance_register_state_unique');
        });

        Schema::table('developmental_observations', function (Blueprint $t) {
            $t->string('rating', 40)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('developmental_observations', function (Blueprint $t) {
            $t->dropColumn('rating');
        });
        Schema::dropIfExists('attendance_register_states');
        Schema::dropIfExists('pupil_correction_requests');
        Schema::dropIfExists('result_component_scores');
        Schema::dropIfExists('classroom_activities');
        Schema::dropIfExists('curriculum_progress');
        Schema::dropIfExists('lesson_plans');
    }
};
