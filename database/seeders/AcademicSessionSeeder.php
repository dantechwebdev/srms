<?php

namespace Database\Seeders;

use App\Models\AcademicSession;
use App\Models\Term;
use Illuminate\Database\Seeder;

/**
 * Seeds one academic session (named for the current calendar year, e.g.
 * "2025/2026") with the three terms Nigerian schools operate on. This is
 * the first-class `academic_sessions`/`terms` structure the mandate
 * requires — see 2025_02_01_000001_create_academic_sessions_and_terms_table.
 */
class AcademicSessionSeeder extends Seeder
{
    public function run(): void
    {
        // Module initialization creates each module's own session/terms;
        // this legacy seeder only fills a completely empty installation.
        if (AcademicSession::exists()) {
            return;
        }

        $startYear = (int) now()->format('Y');

        $session = AcademicSession::firstOrCreate(
            ['name' => "{$startYear}/" . ($startYear + 1)],
            [
                'start_year'  => $startYear,
                'end_year'    => $startYear + 1,
                'start_date'  => now()->startOfYear()->month(9)->day(1),
                'end_date'    => now()->addYear()->month(7)->day(31),
                'is_current'  => true,
            ],
        );

        $terms = [
            ['name' => 'First Term',  'sequence' => 1],
            ['name' => 'Second Term', 'sequence' => 2],
            ['name' => 'Third Term',  'sequence' => 3],
        ];

        foreach ($terms as $i => $term) {
            Term::firstOrCreate(
                ['academic_session_id' => $session->id, 'sequence' => $term['sequence']],
                [
                    'name'       => $term['name'],
                    'is_current' => $i === 0,
                ],
            );
        }

        $this->command?->info("Seeded academic session {$session->name} with 3 terms.");
    }
}
