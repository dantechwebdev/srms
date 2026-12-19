<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('school_classes')->whereNull('section')->update(['section' => 'general']);
        DB::table('subjects')->whereNull('section')->update(['section' => 'general']);

        Schema::table('school_classes', function (Blueprint $table) {
            $table->string('section', 30)->default('general')->nullable(false)->change();
        });

        Schema::table('subjects', function (Blueprint $table) {
            $table->string('section', 30)->default('general')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('school_classes', function (Blueprint $table) {
            $table->string('section', 30)->nullable()->default(null)->change();
        });

        Schema::table('subjects', function (Blueprint $table) {
            $table->string('section', 30)->nullable()->default(null)->change();
        });
    }
};
