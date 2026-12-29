<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nexora Control Center management channel (signed /manage/* API).
 *
 * - manage_audit_logs: append-only, instance-side record of every owner
 *   action (and every denied attempt) so the school can see exactly what
 *   the operator did. No foreign keys: entries must survive deletion of
 *   the accounts/modules they describe.
 * - manage_nonces: seen request nonces for replay rejection (10 minutes).
 * - installation.entitlements: plan/features pushed by the Control Center.
 *   service_status already lives on installation (2025_02_08_000002).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manage_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->string('operator', 255)->nullable()->index();
            $table->string('action', 100)->index();
            $table->string('target_type', 50)->nullable();
            $table->string('target_id', 100)->nullable();
            // success | rejected | denied | error
            $table->string('result', 20)->index();
            $table->json('details')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('manage_nonces', function (Blueprint $table) {
            $table->id();
            $table->string('nonce', 128)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamp('created_at')->nullable();
        });

        if (! Schema::hasColumn('installation', 'entitlements')) {
            Schema::table('installation', function (Blueprint $table) {
                $table->json('entitlements')->nullable();
                $table->timestamp('entitlements_updated_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('manage_nonces');
        Schema::dropIfExists('manage_audit_logs');

        if (Schema::hasColumn('installation', 'entitlements')) {
            Schema::table('installation', function (Blueprint $table) {
                $table->dropColumn(['entitlements', 'entitlements_updated_at']);
            });
        }
    }
};
