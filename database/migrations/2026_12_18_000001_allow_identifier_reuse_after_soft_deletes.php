<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Active-only uniqueness for identifiers belonging to soft-deletable records.
 *
 * MySQL and SQLite both allow multiple NULL values in a unique index. Each
 * generated column therefore contains the original value while its record is
 * active and NULL after soft deletion. The unique index protects concurrent
 * writes while allowing a deleted subject/student/teacher identifier to be
 * reused safely.
 *
 * Permanent identifiers such as admission_number, employee_number, and
 * account email remain unique across deletion because they identify historical
 * records and user accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Add the replacement constraints before dropping the old ones.
        // If generated-column/index creation fails, the original unique
        // constraints still protect the data.
        $this->addActiveUniqueColumn('subjects', 'name', 150, 'active_name', 'subjects_active_name_unique');
        $this->addActiveUniqueColumn('subjects', 'code', 20, 'active_code', 'subjects_active_code_unique');
        $this->addActiveUniqueColumn(
            'students',
            'external_registration_number',
            50,
            'active_external_registration_number',
            'students_active_external_registration_number_unique'
        );
        $this->addActiveUniqueColumn(
            'teachers',
            'external_registration_number',
            50,
            'active_external_registration_number',
            'teachers_active_external_registration_number_unique'
        );

        $this->dropUniqueIndexForColumn('subjects', 'name');
        $this->dropUniqueIndexForColumn('subjects', 'code');
        $this->dropUniqueIndexForColumn('students', 'external_registration_number');
        $this->dropUniqueIndexForColumn('teachers', 'external_registration_number');
    }

    public function down(): void
    {
        // Restore the original constraints first. If records have reused
        // identifiers since this migration ran, rollback stops here and keeps
        // the active-only constraints in place rather than losing uniqueness.
        Schema::table('subjects', function (Blueprint $table) {
            $table->unique('name', 'subjects_name_unique');
            $table->unique('code', 'subjects_code_unique');
        });

        Schema::table('students', function (Blueprint $table) {
            $table->unique('external_registration_number', 'students_nemis_number_unique');
        });

        Schema::table('teachers', function (Blueprint $table) {
            $table->unique('external_registration_number', 'teachers_tsc_number_unique');
        });

        $this->removeActiveUniqueColumn('subjects', 'active_name', 'subjects_active_name_unique');
        $this->removeActiveUniqueColumn('subjects', 'active_code', 'subjects_active_code_unique');
        $this->removeActiveUniqueColumn(
            'students',
            'active_external_registration_number',
            'students_active_external_registration_number_unique'
        );
        $this->removeActiveUniqueColumn(
            'teachers',
            'active_external_registration_number',
            'teachers_active_external_registration_number_unique'
        );
    }

    private function dropUniqueIndexForColumn(string $tableName, string $columnName): void
    {
        $indexes = Schema::getIndexes($tableName);

        foreach ($indexes as $index) {
            if (($index['unique'] ?? false) && ($index['columns'] ?? []) === [$columnName]
                && ! str_contains($index['name'] ?? '', '_active_')) {
                Schema::table($tableName, function (Blueprint $table) use ($index): void {
                    $table->dropUnique($index['name']);
                });

                return;
            }
        }

        throw new RuntimeException("Expected unique index for {$tableName}.{$columnName} was not found.");
    }

    private function addActiveUniqueColumn(
        string $tableName,
        string $sourceColumn,
        int $length,
        string $generatedColumn,
        string $indexName
    ): void {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            // Postgres cannot put a unique constraint on a virtual generated
            // column; a partial unique index gives the same guarantee.
            \Illuminate\Support\Facades\DB::statement(
                "CREATE UNIQUE INDEX {$indexName} ON {$tableName} ({$sourceColumn}) WHERE deleted_at IS NULL"
            );

            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($sourceColumn, $length, $generatedColumn): void {
            $expression = "CASE WHEN deleted_at IS NULL THEN {$sourceColumn} ELSE NULL END";

            $table->string($generatedColumn, $length)
                ->nullable()
                ->virtualAs($expression);
        });

        Schema::table($tableName, function (Blueprint $table) use ($generatedColumn, $indexName): void {
            $table->unique($generatedColumn, $indexName);
        });
    }

    private function removeActiveUniqueColumn(string $tableName, string $generatedColumn, string $indexName): void
    {
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            \Illuminate\Support\Facades\DB::statement("DROP INDEX IF EXISTS {$indexName}");

            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($indexName): void {
            $table->dropUnique($indexName);
        });

        Schema::table($tableName, function (Blueprint $table) use ($generatedColumn): void {
            $table->dropColumn($generatedColumn);
        });
    }
};
