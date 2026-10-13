<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * API keys for the public website integration (mandate Sections 13-14):
 * "Public Website → API → SMS backend", with proper authentication and
 * authorization for any privileged API access, and never exposing the
 * SMS database directly.
 *
 * Deliberately a SEPARATE table from provider_credentials, even though
 * both are "a hashed bearer token with a prefix for lookup" — the two
 * serve entirely different trust boundaries. provider_credentials
 * authenticates Nexora support/maintenance staff with narrow, sensitive
 * operational scopes (cache clearing, health diagnostics). A
 * public_api_key authenticates a public website frontend (this school's
 * own bespoke site, or Nexora's managed default one) and can only ever
 * read the same non-sensitive content the public website page itself
 * shows — there is no scope system here because there is only one thing
 * this key can ever do.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_api_keys', function (Blueprint $table) {
            $table->id();
            $table->string('label', 150)->comment('e.g. "Bespoke website — Acme Web Studio"');
            $table->string('key_hash', 255);
            $table->string('key_prefix', 12)->index();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('revoked_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('public_api_keys');
    }
};
