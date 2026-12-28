<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module-owned settings (2026-12-28 correction): the module is
 * selected at the administrator level and locked to that account
 * until deletion; nothing is inherited from another module.
 *
 * 1. Copy every existing installation-wide school_info value into
 *    each initialized module as level_{code}_{key} (only where the
 *    module has no value yet), so no module loses current
 *    branding/settings; afterwards each diverges independently.
 * 2. Scope provider credentials + public API keys to a module
 *    (backfilled from their creator's module).
 * 3. Drop the shared-identity ownership flag.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('school_info') && Schema::hasTable('school_levels')) {
            $levels = DB::table('school_levels')->whereNotNull('initialized_at')->get(['id', 'code']);
            $rows = DB::table('school_info')->get(['key', 'value', 'label', 'group']);

            foreach ($levels as $level) {
                foreach ($rows as $row) {
                    if (preg_match('/^level_(nursery|primary|secondary)_/', $row->key)) {
                        continue;
                    }
                    $key = 'level_'.$level->code.'_'.$row->key;
                    $exists = DB::table('school_info')->where('key', $key)->exists();
                    if (! $exists) {
                        DB::table('school_info')->insert([
                            'key' => $key,
                            'value' => $row->value,
                            'label' => $row->label,
                            'group' => $row->group,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }

        foreach (['provider_credentials', 'public_api_keys'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'school_level_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->foreignId('school_level_id')->nullable()->constrained('school_levels')->nullOnDelete();
                });
                // Backfill from creator's module where known.
                DB::table($table)
                    ->whereNull('school_level_id')
                    ->whereNotNull('created_by')
                    ->get(['id', 'created_by'])
                    ->each(function ($row) use ($table) {
                        $levelId = DB::table('users')->where('id', $row->created_by)->value('school_level_id');
                        if ($levelId) {
                            DB::table($table)->where('id', $row->id)->update(['school_level_id' => $levelId]);
                        }
                    });
            }
        }

        if (Schema::hasColumn('school_levels', 'is_shared_identity_owner')) {
            Schema::table('school_levels', function (Blueprint $t) {
                $t->dropColumn('is_shared_identity_owner');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('school_levels', 'is_shared_identity_owner')) {
            Schema::table('school_levels', function (Blueprint $t) {
                $t->boolean('is_shared_identity_owner')->default(false);
            });
        }
        foreach (['provider_credentials', 'public_api_keys'] as $table) {
            if (Schema::hasColumn($table, 'school_level_id')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropConstrainedForeignId('school_level_id');
                });
            }
        }
        // Copied level_{code}_* settings rows are left in place:
        // deleting them would destroy module-owned configuration.
    }
};
