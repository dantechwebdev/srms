<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admissions and student transfers as distinct workflows, listed
 * separately from promotion in the build mandate.
 *
 * `admissions` is an intake pipeline BEFORE a student exists as a real
 * `students` row: a prospective student is recorded here (name, date of
 * birth, guardian contact, intended class) and reviewed, and only on
 * approval does AdmissionService create the actual `students` record —
 * mirroring how a real school's admissions office works (an applicant is
 * not yet "a student" in the roll). Rejected/withdrawn applications never
 * become student records at all.
 *
 * `student_transfers` records a transfer event for an EXISTING student —
 * either leaving this school for another (`outgoing`) or arriving from
 * another school (`incoming`, which happens via a normal admission plus
 * a transfer record noting the student's previous school). This is
 * richer than the student_promotions ledger's bare `transferred` status:
 * it captures which school, when, and why, which a promotion event has
 * no fields for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admissions', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number', 30)->unique();

            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->date('date_of_birth');
            $table->string('gender', 10);

            $table->foreignId('intended_class_id')->nullable()->constrained('school_classes')->nullOnDelete();
            $table->foreignId('academic_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();

            $table->string('guardian_name', 200);
            $table->string('guardian_phone', 20);
            $table->string('guardian_email', 255)->nullable();
            $table->string('guardian_relationship', 50)->nullable();
            $table->string('address', 500)->nullable();

            $table->string('previous_school', 255)->nullable()
                  ->comment('Set when this application is itself an incoming transfer');

            $table->enum('status', ['pending', 'under_review', 'admitted', 'rejected', 'withdrawn'])
                  ->default('pending')->index();
            $table->text('review_notes')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();

            // Set only once admitted — the student record this application became.
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();

            $table->timestamps();
        });

        Schema::create('student_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->enum('direction', ['incoming', 'outgoing']);
            $table->string('other_school_name', 255);
            $table->date('transfer_date');
            $table->text('reason')->nullable();
            $table->foreignId('class_id')->nullable()->constrained('school_classes')->nullOnDelete()
                  ->comment('Class the student transferred into (incoming) or was in when they left (outgoing)');
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'direction']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_transfers');
        Schema::dropIfExists('admissions');
    }
};
