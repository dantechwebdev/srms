<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Removes Kenya-specific identifier naming (mandate Section 10).
 *
 * `students.nemis_number` (Kenya's National Education Management Information
 * System student ID) and `teachers.tsc_number` (Kenya's Teachers Service
 * Commission registration number) were rename-only Kenya-specific fields —
 * both were plain, optional, unique free-text identifiers with no
 * Kenya-specific logic attached (confirmed by tracing every reference in
 * StudentService/TeacherService before this change: neither number is
 * validated against a Kenyan format or used in any Kenya-specific
 * computation). Nigeria has no single equivalent national scheme, so rather
 * than substituting one specific Nigerian scheme's name (which would repeat
 * the same mistake for a different country), both become genuinely neutral,
 * general-purpose "external registration number" fields any school can use
 * for whatever government/state/board identifier applies to them (or leave
 * blank).
 *
 * This is a rename, not a drop/recreate — existing data is preserved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->renameColumn('nemis_number', 'external_registration_number');
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->renameColumn('tsc_number', 'external_registration_number');
        });
    }

    public function down(): void
    {
        Schema::table('teachers', function (Blueprint $table) {
            $table->renameColumn('external_registration_number', 'tsc_number');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->renameColumn('external_registration_number', 'nemis_number');
        });
    }
};
