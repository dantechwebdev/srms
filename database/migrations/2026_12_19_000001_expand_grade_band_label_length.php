<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grade_bands', function (Blueprint $table): void {
            $table->string('grade', 50)->change();
        });
    }

    public function down(): void
    {
        Schema::table('grade_bands', function (Blueprint $table): void {
            $table->string('grade', 10)->change();
        });
    }
};
