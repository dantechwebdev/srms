<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'level_admin', 'teacher', 'student', 'parent'])->change();
            $table->unique('school_level_id', 'users_one_level_admin_per_level_unique');
        });
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'level_admin')->update(['role' => 'admin']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_one_level_admin_per_level_unique');
            $table->enum('role', ['admin', 'teacher', 'student', 'parent'])->change();
        });
    }
};
