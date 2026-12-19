<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropUnique('subjects_level_section_active_name_unique');
            $table->dropUnique('subjects_level_section_active_code_unique');

            $table->unique('active_name', 'subjects_active_name_unique');
            $table->unique('active_code', 'subjects_active_code_unique');
        });
    }
};
