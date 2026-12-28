<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bootstrap administrator state.
 *
 * A bootstrap account is a `level_admin` with no school_level_id and
 * bootstrap_pending_at set: the system issued one initial login
 * credential without knowing which level it will administer. On first
 * login (after the forced password change) the holder chooses exactly
 * one level; that choice is stored in school_level_id, this flag is
 * cleared, and the level is locked to the account until deletion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('bootstrap_pending_at')->nullable()->after('school_level_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('bootstrap_pending_at');
        });
    }
};
