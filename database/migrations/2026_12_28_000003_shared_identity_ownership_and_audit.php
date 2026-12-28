<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shared installation-settings boundary (phase 2, 2026-12-28).
 *
 * School identity/branding, public website content, provider access and
 * mail configuration are installation-level records shared by every
 * level module. They are owned by exactly one module — by default the
 * first-initialized module (earliest school_levels.initialized_at,
 * tie-break lowest id) — and only that module's administrators may
 * change them. Ownership belongs to the module, not a person, so any
 * administrator of the owning module can manage them.
 *
 * `is_shared_identity_owner` is the explicit operator override set by
 * `php artisan srms:transfer-shared-identity {level-code}` when the
 * owning module can no longer administer the shared settings. When no
 * level carries the flag, ownership is derived from initialized_at.
 *
 * `shared_settings_audit_logs` records who changed shared settings
 * (actor, module, action, changed keys/labels — never secret values).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('school_levels', 'is_shared_identity_owner')) {
            Schema::table('school_levels', function (Blueprint $table) {
                $table->boolean('is_shared_identity_owner')->default(false);
            });
        }

        if (! Schema::hasTable('shared_settings_audit_logs')) {
            Schema::create('shared_settings_audit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()
                    ->constrained('users')->nullOnDelete();
                $table->foreignId('school_level_id')->nullable()
                    ->constrained('school_levels')->nullOnDelete();
                $table->string('action');
                // Changed setting keys / credential labels only.
                // Secret values (tokens, passwords) are never stored.
                $table->json('details')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();

                $table->index(['action', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_settings_audit_logs');

        if (Schema::hasColumn('school_levels', 'is_shared_identity_owner')) {
            Schema::table('school_levels', function (Blueprint $table) {
                $table->dropColumn('is_shared_identity_owner');
            });
        }
    }
};
