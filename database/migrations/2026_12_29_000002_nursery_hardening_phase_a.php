<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nursery hardening Phase A — additive foundation.
 *
 * Sessions/terms lifecycle fields, calendar events (holidays/events),
 * per-session class availability, curriculum topics, teacher allocation
 * history, pupil medical/pickup fields + pending/withdrawn statuses,
 * hashed/expiring PINs, announcement lifecycle, assessment components,
 * developmental rating options, result amendment audit, controlled
 * cross-module promotion transitions, module audit log and admission
 * number sequences. Nothing existing is dropped; history is preserved.
 * Existing plaintext PINs are hashed in place (HMAC-SHA256 with the app
 * key, same scheme PinService uses) so issued PINs keep working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_sessions', function (Blueprint $t) {
            $t->string('status', 20)->default('draft')->index();
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
        });
        DB::table('academic_sessions')->where('is_current', true)->update(['status' => 'active']);
        DB::table('academic_sessions')->where('is_current', false)->update(['status' => 'closed']);

        Schema::table('terms', function (Blueprint $t) {
            $t->string('status', 20)->default('upcoming')->index();
            $t->date('resumption_date')->nullable();
            $t->date('assessment_start_date')->nullable();
            $t->date('assessment_end_date')->nullable();
            $t->date('result_publication_date')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
        });
        DB::table('terms')->where('is_current', true)->update(['status' => 'active']);

        Schema::create('calendar_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->foreignId('academic_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $t->foreignId('term_id')->nullable()->constrained('terms')->nullOnDelete();
            $t->string('title', 200);
            $t->string('category', 30)->default('event')->index(); // holiday|midterm|exam|event|meeting|other
            $t->date('starts_on');
            $t->date('ends_on');
            $t->boolean('is_school_closed')->default(false)->index();
            $t->string('visibility', 20)->default('all'); // admin|teachers|pupils|all|public
            $t->boolean('is_published')->default(false)->index();
            $t->timestamp('published_at')->nullable();
            $t->text('description')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['school_level_id', 'starts_on', 'ends_on']);
        });

        Schema::create('class_session_availability', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $t->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
            $t->unsignedInteger('capacity')->nullable();
            $t->boolean('is_available')->default(true);
            $t->timestamps();
            $t->unique(['class_id', 'academic_session_id']);
        });

        Schema::create('curriculum_topics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $t->foreignId('term_id')->nullable()->constrained('terms')->nullOnDelete();
            $t->string('title', 200);
            $t->text('objectives')->nullable();
            $t->text('resources')->nullable();
            $t->unsignedInteger('sequence')->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['subject_id', 'sequence']);
        });

        Schema::table('teachers', function (Blueprint $t) {
            $t->string('emergency_contact_name')->nullable();
            $t->string('emergency_contact_phone', 40)->nullable();
            $t->string('next_of_kin')->nullable();
            $t->unsignedInteger('years_of_experience')->nullable();
            $t->string('employment_type', 30)->nullable(); // full_time|part_time|contract|volunteer
        });

        Schema::create('teacher_class_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $t->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $t->foreignId('previous_teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
            $t->foreignId('academic_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $t->boolean('is_primary')->default(true);
            $t->date('effective_from');
            $t->date('effective_to')->nullable();
            $t->string('reason', 500)->nullable();
            $t->foreignId('allocated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['class_id', 'effective_from']);
        });

        // Pupil statuses: pending + withdrawn join the existing set.
        // Enum -> string so the set can grow without enum surgery on
        // MySQL/Postgres; validation lives in StudentStatus + requests.
        Schema::table('students', function (Blueprint $t) {
            $t->string('status', 30)->default('active')->change();
            $t->text('medical_conditions')->nullable();
            $t->text('allergies')->nullable();
            $t->text('medication_notes')->nullable();
            $t->string('blood_group', 10)->nullable();
            $t->string('emergency_contact_name')->nullable();
            $t->string('emergency_contact_phone', 40)->nullable();
            $t->json('authorized_pickup_persons')->nullable();
            $t->string('previous_school')->nullable();
        });

        Schema::table('enrollments', function (Blueprint $t) {
            $t->boolean('is_returning')->default(false);
        });

        // PINs: hashed at rest, expiry, batch, replace chain, usage and
        // failed-attempt tracking.
        Schema::table('report_pins', function (Blueprint $t) {
            // Replace/history needs multiple PIN rows per pupil+period.
            $t->dropUnique('pin_student_session_unique');
            $t->index(['student_id', 'exam_session_id']);
            $t->string('pin', 64)->change();
            $t->string('batch_id', 40)->nullable()->index();
            $t->timestamp('expires_at')->nullable()->index();
            $t->unsignedInteger('use_count')->default(0);
            $t->timestamp('last_used_at')->nullable();
            $t->unsignedInteger('failed_attempts')->default(0);
            $t->timestamp('last_failed_at')->nullable();
            $t->foreignId('replaced_by_id')->nullable()->constrained('report_pins')->nullOnDelete();
        });
        $key = (string) config('app.key');
        DB::table('report_pins')->orderBy('id')->chunkById(200, function ($rows) use ($key) {
            foreach ($rows as $row) {
                if (strlen((string) $row->pin) === 64 && ctype_xdigit((string) $row->pin)) {
                    continue; // already hashed
                }
                DB::table('report_pins')->where('id', $row->id)->update([
                    'pin' => hash_hmac('sha256', strtoupper(trim((string) $row->pin)), $key),
                ]);
            }
        });

        Schema::table('announcements', function (Blueprint $t) {
            $t->string('audience', 30)->default('all')->change();
            $t->string('status', 20)->default('draft')->index(); // draft|scheduled|published|archived
            $t->timestamp('scheduled_for')->nullable();
            $t->timestamp('archived_at')->nullable();
            $t->string('attachment_path')->nullable();
            $t->string('attachment_name')->nullable();
            $t->foreignId('target_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
        });
        DB::table('announcements')->where('is_published', true)->update(['status' => 'published']);

        Schema::create('assessment_components', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->string('name', 100);
            $t->string('code', 30);
            $t->decimal('max_score', 6, 2)->default(0);
            $t->unsignedInteger('sequence')->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['school_level_id', 'code']);
        });

        Schema::create('developmental_rating_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->string('code', 40);
            $t->string('label', 100);
            $t->unsignedInteger('sort_order')->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['school_level_id', 'code']);
        });

        Schema::create('result_amendments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
            $t->foreignId('result_id')->constrained('results')->cascadeOnDelete();
            $t->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('field', 40);
            $t->string('old_value')->nullable();
            $t->string('new_value')->nullable();
            $t->string('reason', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('promotion_transitions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete(); // source module
            $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $t->foreignId('from_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $t->string('to_level_code', 20); // e.g. primary
            $t->foreignId('academic_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            // eligible|pending_acceptance|accepted|rejected|completed
            $t->string('status', 30)->default('eligible')->index();
            $t->text('eligibility_notes')->nullable();
            $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_notes', 500)->nullable();
            $t->timestamps();
            $t->unique(['student_id', 'to_level_code', 'academic_session_id'], 'promotion_transition_unique');
        });

        Schema::create('module_audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action', 80)->index();
            $t->string('entity_type', 80)->nullable();
            $t->unsignedBigInteger('entity_id')->nullable();
            $t->json('details')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->timestamps();
            $t->index(['school_level_id', 'created_at']);
        });

        Schema::create('admission_sequences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $t->unsignedInteger('year');
            $t->unsignedInteger('last_number')->default(0);
            $t->timestamps();
            $t->unique(['school_level_id', 'year']);
        });

        Schema::table('report_card_preparations', function (Blueprint $t) {
            $t->text('admin_remark')->nullable();
            $t->string('progression')->nullable(); // e.g. "Promoted to Nursery 2"
        });
        Schema::table('result_submissions', function (Blueprint $t) {
            $t->timestamp('approved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('result_submissions', fn (Blueprint $t) => $t->dropColumn('approved_at'));
        Schema::table('report_card_preparations', fn (Blueprint $t) => $t->dropColumn(['admin_remark', 'progression']));
        Schema::dropIfExists('admission_sequences');
        Schema::dropIfExists('module_audit_logs');
        Schema::dropIfExists('promotion_transitions');
        Schema::dropIfExists('result_amendments');
        Schema::dropIfExists('developmental_rating_options');
        Schema::dropIfExists('assessment_components');
        Schema::table('announcements', function (Blueprint $t) {
            $t->dropConstrainedForeignId('target_class_id');
            $t->dropColumn(['status', 'scheduled_for', 'archived_at', 'attachment_path', 'attachment_name']);
        });
        Schema::table('report_pins', function (Blueprint $t) {
            $t->dropConstrainedForeignId('replaced_by_id');
            $t->dropIndex(['student_id', 'exam_session_id']);
            $t->dropColumn(['batch_id', 'expires_at', 'use_count', 'last_used_at', 'failed_attempts', 'last_failed_at']);
        });
        Schema::table('enrollments', fn (Blueprint $t) => $t->dropColumn('is_returning'));
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn([
            'medical_conditions', 'allergies', 'medication_notes', 'blood_group',
            'emergency_contact_name', 'emergency_contact_phone',
            'authorized_pickup_persons', 'previous_school',
        ]));
        Schema::dropIfExists('teacher_class_allocations');
        Schema::table('teachers', fn (Blueprint $t) => $t->dropColumn([
            'emergency_contact_name', 'emergency_contact_phone', 'next_of_kin',
            'years_of_experience', 'employment_type',
        ]));
        Schema::dropIfExists('curriculum_topics');
        Schema::dropIfExists('class_session_availability');
        Schema::dropIfExists('calendar_events');
        Schema::table('terms', function (Blueprint $t) {
            $t->dropConstrainedForeignId('closed_by');
            $t->dropColumn(['status', 'resumption_date', 'assessment_start_date',
                'assessment_end_date', 'result_publication_date', 'closed_at']);
        });
        Schema::table('academic_sessions', function (Blueprint $t) {
            $t->dropConstrainedForeignId('closed_by');
            $t->dropColumn(['status', 'closed_at']);
        });
        // Hashed PINs cannot be un-hashed; down() leaves hashes in place.
    }
};
