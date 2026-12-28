<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nursery milestone framework (phase 4).
 *
 * Developmental learning areas + milestones are Nursery-module records
 * (school_level_id + LevelScoped). Observations gain a nullable area tag
 * (existing rows keep their free-text learning_area untouched). Milestone
 * progress is per pupil per term, marked by the class teacher, private
 * until a compiled term summary is reviewed and published to the pupil
 * portal. Forward-only; down() drops only these additive tables/column.
 */
return new class extends Migration
{
    /** Standard early-years areas seeded for an initialized Nursery module. */
    private const STANDARD_AREAS = [
        ['communication-and-language', 'Communication & Language'],
        ['personal-social-emotional', 'Personal, Social & Emotional Development'],
        ['physical-development', 'Physical Development'],
        ['literacy', 'Literacy'],
        ['mathematics', 'Mathematics'],
        ['understanding-the-world', 'Understanding the World'],
        ['expressive-arts', 'Expressive Arts & Design'],
    ];

    public function up(): void
    {
        Schema::create('developmental_learning_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('slug', 120);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_level_id', 'slug'], 'dev_area_level_slug_unique');
        });

        Schema::create('developmental_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $table->foreignId('learning_area_id')->constrained('developmental_learning_areas')->cascadeOnDelete();
            $table->string('statement', 500);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['learning_area_id', 'is_active', 'sort_order'], 'dev_milestone_area_idx');
        });

        Schema::create('developmental_milestone_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $table->foreignId('milestone_id')->constrained('developmental_milestones')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained('terms')->cascadeOnDelete();
            // emerging | developing | secure
            $table->string('progress', 20);
            $table->timestamps();

            $table->unique(['milestone_id', 'student_id', 'term_id'], 'dev_progress_unique');
            $table->index(['student_id', 'term_id'], 'dev_progress_pupil_term_idx');
        });

        Schema::create('nursery_term_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_level_id')->constrained('school_levels')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained('terms')->cascadeOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            // draft (teacher-compiled) -> reviewed (Nursery admin) -> published (pupil portal)
            $table->string('status', 20)->default('draft');
            $table->text('teacher_comment')->nullable();
            // Compiled payload frozen at publish: published observations by
            // area + milestone progress. Portal reads only this snapshot.
            $table->json('snapshot')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'term_id'], 'nursery_summary_pupil_term_unique');
            $table->index(['status', 'term_id'], 'nursery_summary_status_idx');
        });

        Schema::table('developmental_observations', function (Blueprint $table) {
            $table->foreignId('learning_area_id')->nullable()
                ->constrained('developmental_learning_areas')->nullOnDelete();
        });

        // Backfill: an already-initialized Nursery module gets the standard
        // areas now. A not-yet-initialized Nursery gets them from
        // LevelModuleService::initialize() when it registers. Idempotent via
        // the (school_level_id, slug) unique index.
        $nurseryId = DB::table('school_levels')
            ->where('code', 'nursery')
            ->whereNotNull('initialized_at')
            ->value('id');

        if ($nurseryId) {
            $now = now();
            foreach (self::STANDARD_AREAS as $i => [$slug, $name]) {
                DB::table('developmental_learning_areas')->insertOrIgnore([
                    'school_level_id' => $nurseryId,
                    'name' => $name,
                    'slug' => $slug,
                    'sort_order' => $i + 1,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('developmental_observations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('learning_area_id');
        });
        Schema::dropIfExists('nursery_term_summaries');
        Schema::dropIfExists('developmental_milestone_progress');
        Schema::dropIfExists('developmental_milestones');
        Schema::dropIfExists('developmental_learning_areas');
    }
};
