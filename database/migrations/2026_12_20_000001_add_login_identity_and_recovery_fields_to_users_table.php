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
            $table->string('login_id')->nullable()->unique()->after('email');
            $table->string('recovery_method', 10)->nullable()->after('login_id');
            $table->string('recovery_contact')->nullable()->after('recovery_method');
            $table->timestamp('recovery_verified_at')->nullable()->after('recovery_contact');
            $table->timestamp('account_activated_at')->nullable()->after('recovery_verified_at');
            $table->string('email')->nullable()->change();
        });

        $sequences = ['teacher' => 0, 'student' => 0];
        foreach (DB::table('users')->whereIn('role', ['teacher', 'student'])->orderBy('id')->get(['id', 'role', 'login_id']) as $user) {
            if ($user->login_id) {
                continue;
            }

            $sequences[$user->role]++;
            $prefix = $user->role === 'teacher' ? 'SRM-TCH-' : 'SRM-STU-';
            DB::table('users')->where('id', $user->id)->update([
                'login_id' => $prefix . str_pad((string) $sequences[$user->role], 8, '0', STR_PAD_LEFT),
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['login_id']);
            $table->dropColumn([
                'login_id',
                'recovery_method',
                'recovery_contact',
                'recovery_verified_at',
                'account_activated_at',
            ]);
            $table->string('email')->nullable(false)->change();
        });
    }
};
