<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Teacher Operations & Report Card Studio — Stage 2 (Phases 6–9).
 *
 * Additive only. Module-owned report templates (materialised system
 * designs + custom duplicates) with version history, an immutable
 * issued-report archive (frozen design + data snapshots + PDF path),
 * a studio audit trail, and learner photo-update requests. The
 * existing report-card snapshot/SHA/PIN subsystem is untouched; cards
 * only gain nullable template/design references frozen at generation.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('report_templates')) {
            Schema::create('report_templates', function (Blueprint $t) {
                $t->id();
                $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
                // nursery|primary|secondary — activation is refused when
                // this does not match the owning module's code.
                $t->string('module_code', 20);
                // System catalogue key; null for custom duplicates.
                $t->string('system_key')->nullable();
                $t->string('name');
                $t->text('description')->nullable();
                $t->string('tier', 10)->default('free'); // free|premium
                $t->string('status', 20)->default('draft'); // draft|active|archived
                $t->boolean('is_system')->default(false);
                $t->foreignId('parent_template_id')->nullable()
                    ->constrained('report_templates')->nullOnDelete();
                $t->json('design'); // structured component layout (validated)
                $t->json('personalization')->nullable(); // quick personalization
                $t->unsignedInteger('version')->default(1);
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('activated_at')->nullable();
                $t->timestamps();
                $t->unique(['school_level_id', 'system_key'], 'report_templates_system_unique');
                $t->index(['school_level_id', 'status'], 'report_templates_status_idx');
            });
        }

        if (! Schema::hasTable('report_template_versions')) {
            Schema::create('report_template_versions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('report_template_id')->constrained('report_templates')->cascadeOnDelete();
                $t->unsignedInteger('version');
                $t->json('design');
                $t->json('personalization')->nullable();
                $t->string('note')->nullable();
                $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
                $t->unique(['report_template_id', 'version'], 'report_template_versions_unique');
            });
        }

        if (! Schema::hasTable('report_card_issues')) {
            Schema::create('report_card_issues', function (Blueprint $t) {
                $t->id();
                $t->foreignId('report_card_id')->constrained('report_cards')->cascadeOnDelete();
                $t->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
                $t->foreignId('report_template_id')->nullable()
                    ->constrained('report_templates')->nullOnDelete();
                $t->unsignedInteger('template_version')->nullable();
                // Immutable archive: exactly what was issued.
                $t->json('design_snapshot')->nullable();
                $t->json('data_snapshot');
                $t->string('content_hash', 64);
                $t->string('pdf_path')->nullable();
                $t->string('status', 20)->default('issued'); // issued|superseded
                $t->foreignId('correction_of_id')->nullable()
                    ->constrained('report_card_issues')->nullOnDelete();
                $t->text('correction_reason')->nullable();
                $t->string('previous_hash', 64)->nullable();
                $t->json('metadata')->nullable(); // approval/publication/stamp
                $t->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('issued_at')->nullable();
                $t->timestamps();
                $t->index(['report_card_id', 'status'], 'report_card_issues_card_idx');
            });
        }

        if (! Schema::hasTable('report_studio_events')) {
            Schema::create('report_studio_events', function (Blueprint $t) {
                $t->id();
                $t->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
                $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $t->string('action', 60);
                $t->string('subject_type', 60)->nullable();
                $t->unsignedBigInteger('subject_id')->nullable();
                $t->json('metadata')->nullable();
                $t->timestamps();
                $t->index(['school_level_id', 'action'], 'report_studio_events_idx');
            });
        }

        if (! Schema::hasTable('student_photo_requests')) {
            Schema::create('student_photo_requests', function (Blueprint $t) {
                $t->id();
                $t->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
                $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $t->string('photo_path');
                $t->string('previous_photo_path')->nullable();
                $t->string('status', 20)->default('pending'); // pending|approved|rejected
                $t->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
                $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamp('reviewed_at')->nullable();
                $t->string('review_note')->nullable();
                $t->timestamps();
                $t->index(['school_level_id', 'status'], 'student_photo_requests_idx');
            });
        }

        if (Schema::hasTable('report_cards')) {
            Schema::table('report_cards', function (Blueprint $t) {
                if (! Schema::hasColumn('report_cards', 'report_template_id')) {
                    $t->foreignId('report_template_id')->nullable()
                        ->constrained('report_templates')->nullOnDelete();
                }
                if (! Schema::hasColumn('report_cards', 'template_version')) {
                    $t->unsignedInteger('template_version')->nullable();
                }
                if (! Schema::hasColumn('report_cards', 'design_snapshot')) {
                    $t->json('design_snapshot')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('report_cards')) {
            Schema::table('report_cards', function (Blueprint $t) {
                foreach (['design_snapshot', 'template_version'] as $col) {
                    if (Schema::hasColumn('report_cards', $col)) {
                        $t->dropColumn($col);
                    }
                }
                if (Schema::hasColumn('report_cards', 'report_template_id')) {
                    $t->dropConstrainedForeignId('report_template_id');
                }
            });
        }
        Schema::dropIfExists('student_photo_requests');
        Schema::dropIfExists('report_studio_events');
        Schema::dropIfExists('report_card_issues');
        Schema::dropIfExists('report_template_versions');
        Schema::dropIfExists('report_templates');
    }
};
