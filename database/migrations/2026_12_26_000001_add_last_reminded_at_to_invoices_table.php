<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fee reminder emails: track when a reminder was last successfully sent
 * for an invoice so admins can see it on the invoice page and avoid
 * spamming guardians. Null = never reminded.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('invoices', 'last_reminded_at')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->timestamp('last_reminded_at')->nullable()->after('due_date');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoices', 'last_reminded_at')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->dropColumn('last_reminded_at');
            });
        }
    }
};
