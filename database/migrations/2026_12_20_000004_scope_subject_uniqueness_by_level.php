<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            // Postgres path uses partial unique indexes on the source columns
            // (no generated active_* columns); rescope them by level/section.
            DB::statement('DROP INDEX IF EXISTS subjects_active_name_unique');
            DB::statement('DROP INDEX IF EXISTS subjects_active_code_unique');
            DB::statement('CREATE UNIQUE INDEX subjects_level_section_active_name_unique ON subjects (school_level_id, section, name) WHERE deleted_at IS NULL');
            DB::statement('CREATE UNIQUE INDEX subjects_level_section_active_code_unique ON subjects (school_level_id, section, code) WHERE deleted_at IS NULL');

            return;
        }

        Schema::table('subjects', function (Blueprint $table) {
            $table->dropUnique('subjects_active_name_unique');
            $table->dropUnique('subjects_active_code_unique');

            $table->unique(
                ['school_level_id', 'section', 'active_name'],
                'subjects_level_section_active_name_unique'
            );
            $table->unique(
                ['school_level_id', 'section', 'active_code'],
                'subjects_level_section_active_code_unique'
            );
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS subjects_level_section_active_name_unique');
            DB::statement('DROP INDEX IF EXISTS subjects_level_section_active_code_unique');
            DB::statement('CREATE UNIQUE INDEX subjects_active_name_unique ON subjects (name) WHERE deleted_at IS NULL');
            DB::statement('CREATE UNIQUE INDEX subjects_active_code_unique ON subjects (code) WHERE deleted_at IS NULL');

            return;
        }

        Schema::table('subjects', function (Blueprint $table) {
            $table->dropUnique('subjects_level_section_active_name_unique');
            $table->dropUnique('subjects_level_section_active_code_unique');

            $table->unique('active_name', 'subjects_active_name_unique');
            $table->unique('active_code', 'subjects_active_code_unique');
        });
    }
};
