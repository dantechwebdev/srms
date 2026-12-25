<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Setup-wizard persistence (Phase A).
 *
 * - users.setup_prompt_dismissed_at: set the first time an admin /
 *   level_admin chooses "Go to Dashboard" on the first-login setup
 *   prompt. Null means the prompt may still be shown (while setup is
 *   incomplete); the wizard itself stays reachable either way.
 * - setup_progress: one row per skipped optional wizard step, scoped
 *   to the whole school ('school') or to one school level
 *   ('level:{id}'). scope_key is a plain string so the unique index
 *   actually dedupes the school scope too (a nullable level id would
 *   not, on either SQLite or Postgres). Skipping is therefore safe to
 *   retry: updateOrCreate on (scope_key, step_key) never duplicates.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'setup_prompt_dismissed_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('setup_prompt_dismissed_at')->nullable();
            });
        }

        if (! Schema::hasTable('setup_progress')) {
            Schema::create('setup_progress', function (Blueprint $table) {
                $table->id();
                $table->string('scope_key', 40); // 'school' or 'level:{id}'
                $table->foreignId('school_level_id')->nullable()
                    ->constrained('school_levels')->cascadeOnDelete();
                $table->string('step_key', 60);
                $table->string('status', 20)->default('skipped');
                $table->foreignId('skipped_by')->nullable()
                    ->constrained('users')->nullOnDelete();
                $table->timestamp('skipped_at')->nullable();
                $table->timestamps();

                $table->unique(['scope_key', 'step_key']);
                $table->index('school_level_id');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('setup_progress');

        if (Schema::hasColumn('users', 'setup_prompt_dismissed_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('setup_prompt_dismissed_at');
            });
        }
    }
};
