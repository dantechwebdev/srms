<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mandate Section 18: a service state the Control Center can manage —
 * Active → Renewal Due → Grace Period → Suspended → Archived/Decommissioned.
 *
 * This column records the state; it does not drive it. Nothing in this
 * application ties its own existence to DNS or domain expiry — the Nexora
 * service agreement, administered through the Control Center via the
 * provider boundary, is what changes this value. See
 * App\Services\Provider\InstallationService::setServiceStatus() for the
 * only place this changes, and App\Http\Middleware\EnforceServiceStatus
 * for how the SMS behaves differently (but never destructively) at each
 * state.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('installation', function (Blueprint $table) {
            $table->string('service_status', 30)->default('active')->after('provider_integration_enabled');
            $table->timestamp('service_status_changed_at')->nullable()->after('service_status');
            $table->timestamp('grace_period_ends_at')->nullable()->after('service_status_changed_at');
            $table->text('service_status_note')->nullable()->after('grace_period_ends_at');
        });
    }

    public function down(): void
    {
        Schema::table('installation', function (Blueprint $table) {
            $table->dropColumn(['service_status', 'service_status_changed_at', 'grace_period_ends_at', 'service_status_note']);
        });
    }
};
