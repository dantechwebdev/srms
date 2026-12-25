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
            // Laravel's enum()->change() generates invalid Postgres syntax;
            // swap the check constraint directly instead.
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin', 'level_admin', 'teacher', 'student', 'parent'))");
            Schema::table('users', function (Blueprint $table) {
                $table->unique('school_level_id', 'users_one_level_admin_per_level_unique');
            });

            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'level_admin', 'teacher', 'student', 'parent'])->change();
            $table->unique('school_level_id', 'users_one_level_admin_per_level_unique');
        });
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'level_admin')->update(['role' => 'admin']);

        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_one_level_admin_per_level_unique');
            });
            DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('admin', 'teacher', 'student', 'parent'))");

            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_one_level_admin_per_level_unique');
            $table->enum('role', ['admin', 'teacher', 'student', 'parent'])->change();
        });
    }
};
