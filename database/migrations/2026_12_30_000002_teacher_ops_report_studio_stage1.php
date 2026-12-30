<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teacher Operations & Report Card Studio — Stage 1.
 *
 * Additive only. Distinct subject remarks vs general remarks (versioned,
 * teacher/session/term linked), admin-configurable remark suggestions and
 * behavioural/psychomotor categories + rating options per module, and the
 * unified report pipeline on the existing preparation row (the class
 * reporting unit) with an append-only event audit. Existing result,
 * attendance, snapshot/SHA/PIN subsystems are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('subject_remarks')) {
            Schema::create('subject_remarks', function (Blueprint $t) {
                $t->id();
                $t->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
                $t->foreignId('exam_session_id')->constrained('exam_sessions')->cascadeOnDelete();
                $t->foreignId('academic_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
                $t->foreignId('term_id')->nullable()->constrained('terms')->nullOnDelete();
                $t->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
                $t->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
                $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $t->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
                $t->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
                $t->text('body');
                $t->string('status')->default('draft'); // draft|submitted
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
                $t->unique(['exam_session_id', 'student_id', 'subject_id'], 'subject_remarks_unique');
                $t->index(['class_id', 'stream_id', 'exam_session_id'], 'subject_remarks_scope_idx');
            });
        }

        if (! Schema::hasTable('general_remarks')) {
            Schema::create('general_remarks', function (Blueprint $t) {
                $t->id();
                $t->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
                $t->foreignId('exam_session_id')->constrained('exam_sessions')->cascadeOnDelete();
                $t->foreignId('academic_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
                $t->foreignId('term_id')->nullable()->constrained('terms')->nullOnDelete();
                $t->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
                $t->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
                $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $t->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
                $t->text('body');
                $t->string('status')->default('draft');
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
                $t->unique(['exam_session_id', 'student_id'], 'general_remarks_unique');
                $t->index(['class_id', 'stream_id', 'exam_session_id'], 'general_remarks_scope_idx');
            });
        }

        if (! Schema::hasTable('remark_suggestions')) {
            Schema::create('remark_suggestions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
                $t->string('kind'); // subject|general
                $t->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
                $t->string('text', 500);
                $t->unsignedInteger('sort_order')->default(0);
                $t->boolean('is_active')->default(true);
                $t->timestamps();
                $t->index(['school_level_id', 'kind', 'is_active'], 'remark_suggestions_idx');
            });
        }

        if (! Schema::hasTable('behaviour_categories')) {
            Schema::create('behaviour_categories', function (Blueprint $t) {
                $t->id();
                $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
                $t->string('domain'); // behavioural|psychomotor
                $t->string('name', 120);
                $t->unsignedInteger('sort_order')->default(0);
                $t->boolean('is_active')->default(true);
                $t->timestamps();
                $t->unique(['school_level_id', 'domain', 'name'], 'behaviour_categories_unique');
            });
        }

        if (! Schema::hasTable('behaviour_rating_options')) {
            Schema::create('behaviour_rating_options', function (Blueprint $t) {
                $t->id();
                $t->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
                $t->string('domain'); // behavioural|psychomotor
                $t->string('label', 80);
                $t->string('value', 40);
                $t->unsignedInteger('sort_order')->default(0);
                $t->boolean('is_active')->default(true);
                $t->timestamps();
                $t->unique(['school_level_id', 'domain', 'value'], 'behaviour_options_unique');
            });
        }

        if (! Schema::hasTable('behaviour_ratings')) {
            Schema::create('behaviour_ratings', function (Blueprint $t) {
                $t->id();
                $t->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
                $t->foreignId('exam_session_id')->constrained('exam_sessions')->cascadeOnDelete();
                $t->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
                $t->foreignId('stream_id')->nullable()->constrained('streams')->nullOnDelete();
                $t->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $t->foreignId('behaviour_category_id')->constrained('behaviour_categories')->cascadeOnDelete();
                $t->foreignId('teacher_id')->nullable()->constrained('teachers')->nullOnDelete();
                $t->string('rating', 40);
                $t->string('status')->default('draft');
                $t->unsignedInteger('version')->default(1);
                $t->timestamps();
                $t->unique(['exam_session_id', 'student_id', 'behaviour_category_id'], 'behaviour_ratings_unique');
            });
        }

        if (Schema::hasTable('report_card_preparations')) {
            Schema::table('report_card_preparations', function (Blueprint $t) {
                if (! Schema::hasColumn('report_card_preparations', 'pipeline_status')) {
                    $t->string('pipeline_status')->default('draft')->index();
                }
                foreach (['admin_review_at', 'approved_at', 'stamped_at', 'published_at', 'archived_at'] as $col) {
                    if (! Schema::hasColumn('report_card_preparations', $col)) {
                        $t->timestamp($col)->nullable();
                    }
                }
                foreach (['stamped_by', 'published_by', 'archived_by'] as $col) {
                    if (! Schema::hasColumn('report_card_preparations', $col)) {
                        $t->foreignId($col)->nullable()->constrained('users')->nullOnDelete();
                    }
                }
            });
            // Backfill pipeline state from the legacy preparation status.
            DB::table('report_card_preparations')->where('status', 'submitted')
                ->update(['pipeline_status' => 'class_submitted']);
            DB::table('report_card_preparations')->where('status', 'approved')
                ->update(['pipeline_status' => 'approved']);
            DB::table('report_card_preparations')->where('status', 'returned')
                ->update(['pipeline_status' => 'returned_for_correction']);
        }

        if (! Schema::hasTable('report_pipeline_events')) {
            Schema::create('report_pipeline_events', function (Blueprint $t) {
                $t->id();
                $t->foreignId('report_card_preparation_id')->constrained('report_card_preparations')->cascadeOnDelete();
                $t->string('from_status')->nullable();
                $t->string('to_status');
                $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $t->text('reason')->nullable();
                $t->json('meta')->nullable();
                $t->timestamps();
                $t->index(['report_card_preparation_id', 'id'], 'pipeline_events_idx');
            });
        }

        if (Schema::hasTable('teacher_class_allocations')
            && ! Schema::hasColumn('teacher_class_allocations', 'term_id')) {
            Schema::table('teacher_class_allocations', function (Blueprint $t) {
                $t->foreignId('term_id')->nullable()->constrained('terms')->nullOnDelete();
            });
        }

        $this->seedDefaults();
    }

    /** Age-appropriate, admin-editable defaults per existing module. */
    private function seedDefaults(): void
    {
        if (! Schema::hasTable('school_levels')) {
            return;
        }
        $now = now();
        $defaults = [
            'nursery' => [
                'behavioural' => ['Sharing and kindness', 'Following routines', 'Confidence and participation'],
                'psychomotor' => ['Fine motor control', 'Gross motor coordination', 'Hand–eye coordination'],
                'options' => [['Emerging', 'emerging'], ['Developing', 'developing'], ['Secure', 'secure']],
            ],
            'primary' => [
                'behavioural' => ['Punctuality', 'Neatness', 'Cooperation', 'Respect'],
                'psychomotor' => ['Handwriting', 'Drawing and craft', 'Sports and games'],
                'options' => [['Needs support', 'needs_support'], ['Fair', 'fair'], ['Good', 'good'], ['Excellent', 'excellent']],
            ],
            'secondary' => [
                'behavioural' => ['Punctuality', 'Discipline', 'Leadership', 'Teamwork'],
                'psychomotor' => ['Practical skills', 'Sports and games', 'Creative arts'],
                'options' => [['Poor', 'poor'], ['Fair', 'fair'], ['Good', 'good'], ['Very good', 'very_good'], ['Excellent', 'excellent']],
            ],
        ];
        foreach (DB::table('school_levels')->get(['id', 'code']) as $level) {
            $set = $defaults[strtolower((string) $level->code)] ?? $defaults['primary'];
            foreach (['behavioural', 'psychomotor'] as $domain) {
                foreach ($set[$domain] as $i => $name) {
                    DB::table('behaviour_categories')->insertOrIgnore([
                        'school_level_id' => $level->id, 'domain' => $domain, 'name' => $name,
                        'sort_order' => $i, 'is_active' => true,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
                foreach ($set['options'] as $i => [$label, $value]) {
                    DB::table('behaviour_rating_options')->insertOrIgnore([
                        'school_level_id' => $level->id, 'domain' => $domain,
                        'label' => $label, 'value' => $value, 'sort_order' => $i,
                        'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
            $suggestions = [
                ['subject', 'Excellent performance; keep it up.'],
                ['subject', 'Good effort; more practice will raise this further.'],
                ['subject', 'Fair performance; needs consistent revision.'],
                ['subject', 'Needs improvement; extra support recommended.'],
                ['general', 'A well-behaved and hardworking learner.'],
                ['general', 'Shows steady progress; keep encouraging good study habits.'],
                ['general', 'Needs closer supervision of homework and punctuality.'],
            ];
            foreach ($suggestions as $i => [$kind, $text]) {
                $exists = DB::table('remark_suggestions')
                    ->where('school_level_id', $level->id)->where('kind', $kind)
                    ->where('text', $text)->exists();
                if (! $exists) {
                    DB::table('remark_suggestions')->insert([
                        'school_level_id' => $level->id, 'kind' => $kind, 'subject_id' => null,
                        'text' => $text, 'sort_order' => $i, 'is_active' => true,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('report_pipeline_events');
        Schema::dropIfExists('behaviour_ratings');
        Schema::dropIfExists('behaviour_rating_options');
        Schema::dropIfExists('behaviour_categories');
        Schema::dropIfExists('remark_suggestions');
        Schema::dropIfExists('general_remarks');
        Schema::dropIfExists('subject_remarks');
        if (Schema::hasTable('report_card_preparations')) {
            Schema::table('report_card_preparations', function (Blueprint $t) {
                foreach (['stamped_by', 'published_by', 'archived_by'] as $col) {
                    if (Schema::hasColumn('report_card_preparations', $col)) {
                        $t->dropConstrainedForeignId($col);
                    }
                }
                $cols = array_values(array_filter(
                    ['pipeline_status', 'admin_review_at', 'approved_at', 'stamped_at', 'published_at', 'archived_at'],
                    fn ($c) => Schema::hasColumn('report_card_preparations', $c)));
                if ($cols) {
                    $t->dropColumn($cols);
                }
            });
        }
        if (Schema::hasTable('teacher_class_allocations')
            && Schema::hasColumn('teacher_class_allocations', 'term_id')) {
            Schema::table('teacher_class_allocations', function (Blueprint $t) {
                $t->dropConstrainedForeignId('term_id');
            });
        }
    }
};
