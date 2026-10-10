<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Provider integration boundary — the secure interface a future external
 * Nexora Control Center will use to manage a fleet of independently
 * deployed, single-tenant school installations.
 *
 * This is deliberately NOT multi-tenancy. There is exactly one row in
 * `installation` per deployed application (a singleton, enforced at the
 * application layer, not by a unique-per-tenant key), representing this one
 * school's installation identity. It carries no other school's data and
 * this application never reads or writes another installation's database.
 *
 * `provider_credentials` holds hashed, scoped, rotatable, revocable
 * provider-side credentials — never a hardcoded password or bypass. Each
 * credential has an explicit scope (a fixed permission set) and can be
 * revoked or expired independently, matching the "authenticated, scoped,
 * auditable, rotatable, revocable" requirements for provider access.
 *
 * `provider_audit_logs` is append-only (no updated_at), mirroring the
 * pattern already proven correct in `report_card_audit_logs` — every
 * provider action, successful or not, leaves a permanent record.
 *
 * `provider_telemetry_snapshots` stores the most recent operational
 * health snapshot generated locally (see HealthCheckService) so it can be
 * reported to the provider on request, without the provider needing
 * standing access to the school's live database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installation', function (Blueprint $table) {
            $table->id();
            $table->string('installation_id', 40)->unique()
                  ->comment('Stable, non-secret identifier, e.g. NXR-SCHOOL-00027');
            $table->string('school_name', 255)->nullable();
            $table->string('app_version', 40)->nullable();
            $table->string('build_id', 100)->nullable();
            $table->timestamp('installed_at')->nullable();
            $table->timestamp('last_provider_contact_at')->nullable();
            $table->boolean('provider_integration_enabled')->default(false)
                  ->comment('Master off-switch: when false, the provider endpoints refuse all requests');
            $table->timestamps();
        });

        Schema::create('provider_credentials', function (Blueprint $table) {
            $table->id();
            $table->string('label', 150)->comment('Human-readable identity, e.g. "Nexora Support — Q1 2026"');
            $table->string('token_hash', 255)->comment('Hashed bearer token; the plaintext is shown once at creation');
            $table->string('token_prefix', 12)->index()
                  ->comment('First few characters of the token, stored in plaintext for lookup without a full-table hash scan');
            $table->json('scopes')->comment('Explicit permission scopes, e.g. ["health:read","telemetry:read","maintenance:cache"]');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->timestamps();

            $table->index(['revoked_at', 'expires_at']);
        });

        Schema::create('provider_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_credential_id')->nullable()
                  ->constrained('provider_credentials')->nullOnDelete();
            $table->string('action', 100)->index()->comment('e.g. health.read, maintenance.cache_clear, update.check');
            $table->enum('outcome', ['success', 'denied', 'error'])->index();
            $table->string('reason', 255)->nullable()->comment('Ticket/reference/reason supplied by the provider, if any');
            $table->json('context')->nullable()->comment('Safe, non-sensitive request context');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at');
            // Append-only: no updated_at, matching report_card_audit_logs.
        });

        Schema::create('provider_telemetry_snapshots', function (Blueprint $table) {
            $table->id();
            $table->enum('status', ['healthy', 'warning', 'critical'])->index();
            $table->json('payload')->comment('Structured, non-sensitive health/telemetry data — see HealthCheckService');
            $table->timestamp('generated_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_telemetry_snapshots');
        Schema::dropIfExists('provider_audit_logs');
        Schema::dropIfExists('provider_credentials');
        Schema::dropIfExists('installation');
    }
};
