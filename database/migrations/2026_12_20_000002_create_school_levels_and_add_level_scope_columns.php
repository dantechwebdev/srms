<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_levels', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            $table->boolean('is_active')->default(false)->index();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $now = now();
        DB::table('school_levels')->insertOrIgnore([
            ['code' => 'nursery', 'name' => 'Nursery', 'is_active' => false, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'primary', 'name' => 'Primary', 'is_active' => false, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'secondary', 'name' => 'Secondary', 'is_active' => false, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('school_level_id')->nullable()->after('role')
                ->constrained('school_levels')->restrictOnDelete();
        });

        Schema::table('school_classes', function (Blueprint $table) {
            $table->foreignId('school_level_id')->nullable()->after('level')
                ->constrained('school_levels')->restrictOnDelete();
            $table->string('section', 30)->nullable()->after('school_level_id')
                ->comment('Secondary only: junior or senior');
        });

        Schema::table('subjects', function (Blueprint $table) {
            $table->foreignId('school_level_id')->nullable()->after('code')
                ->constrained('school_levels')->restrictOnDelete();
            $table->string('section', 30)->nullable()->after('school_level_id')
                ->comment('Secondary only: junior or senior');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->dropForeign(['school_level_id']);
            $table->dropColumn(['school_level_id', 'section']);
        });

        Schema::table('school_classes', function (Blueprint $table) {
            $table->dropForeign(['school_level_id']);
            $table->dropColumn(['school_level_id', 'section']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['school_level_id']);
            $table->dropColumn('school_level_id');
        });

        Schema::dropIfExists('school_levels');
    }
};
