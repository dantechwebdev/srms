<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('school_level_id')->nullable()->after('user_id')
                ->constrained('school_levels')->restrictOnDelete();
        });

        foreach (DB::table('students')->whereNotNull('class_id')->get(['id', 'class_id']) as $student) {
            $levelId = DB::table('school_classes')->where('id', $student->class_id)->value('school_level_id');
            if ($levelId) {
                DB::table('students')->where('id', $student->id)->update(['school_level_id' => $levelId]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropForeign(['school_level_id']);
            $table->dropColumn('school_level_id');
        });
    }
};
