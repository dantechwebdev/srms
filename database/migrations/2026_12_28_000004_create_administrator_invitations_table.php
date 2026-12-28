<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Email invitations for additional module administrators (phase 3).
 *
 * An existing administrator of a level module invites another
 * administrator by email; the invitee sets their own name/password via
 * a single-use link. The module is always the inviter's (server-side),
 * the token is stored only as a SHA-256 hash, and invitations expire
 * (72 hours) and can be resent (token rotated) or revoked while
 * pending. Forward-only, portable schema-builder operations only
 * (sqlite/mysql/postgres).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('administrator_invitations')) {
            return;
        }

        Schema::create('administrator_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_level_id')
                ->constrained('school_levels')->cascadeOnDelete();
            $table->string('email');
            // SHA-256 of the emailed token; plaintext is never stored.
            $table->char('token_hash', 64)->unique();
            // pending | accepted | revoked | expired
            $table->string('status', 20)->default('pending');
            $table->foreignId('invited_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->foreignId('accepted_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['school_level_id', 'status']);
            $table->index(['email', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('administrator_invitations');
    }
};
