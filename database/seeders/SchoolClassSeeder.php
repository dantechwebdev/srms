<?php

namespace Database\Seeders;

use App\Models\SchoolClass;
use App\Models\SchoolLevel;
use App\Models\Stream;
use Illuminate\Database\Seeder;

/**
 * Seeds a Nigerian-appropriate default class structure: Nursery, Primary
 * 1-6, JSS1-3, SS1-3. Junior class arms use plain letter arms (JSS1A,
 * JSS1B); senior classes get the three most common Nigerian streams
 * (Science, Arts, Commercial) as a starting point — NOT because every
 * school has exactly these three (a school can rename, remove, or add
 * streams freely via the Class/Stream admin UI; `streams.name` is a plain
 * string, not an enum, for exactly this reason), but because a fresh
 * installation needs some sensible starting data rather than none.
 */
class SchoolClassSeeder extends Seeder
{
    public function run(): void
    {
        $structure = [
            ['name' => 'Nursery 1', 'level' => 'Nursery',  'arms' => ['A', 'B']],
            ['name' => 'Nursery 2', 'level' => 'Nursery',  'arms' => ['A', 'B']],
            ['name' => 'Nursery 3', 'level' => 'Nursery',  'arms' => ['A', 'B']],
            ['name' => 'Primary 1', 'level' => 'Primary',  'arms' => ['A', 'B']],
            ['name' => 'Primary 2', 'level' => 'Primary',  'arms' => ['A', 'B']],
            ['name' => 'Primary 3', 'level' => 'Primary',  'arms' => ['A', 'B']],
            ['name' => 'Primary 4', 'level' => 'Primary',  'arms' => ['A', 'B']],
            ['name' => 'Primary 5', 'level' => 'Primary',  'arms' => ['A', 'B']],
            ['name' => 'Primary 6', 'level' => 'Primary',  'arms' => ['A', 'B']],
            ['name' => 'JSS1',      'level' => 'Junior Secondary', 'arms' => ['A', 'B']],
            ['name' => 'JSS2',      'level' => 'Junior Secondary', 'arms' => ['A', 'B']],
            ['name' => 'JSS3',      'level' => 'Junior Secondary', 'arms' => ['A', 'B']],
            ['name' => 'SS1',       'level' => 'Senior Secondary', 'arms' => ['Science', 'Arts', 'Commercial']],
            ['name' => 'SS2',       'level' => 'Senior Secondary', 'arms' => ['Science', 'Arts', 'Commercial']],
            ['name' => 'SS3',       'level' => 'Senior Secondary', 'arms' => ['Science', 'Arts', 'Commercial']],
        ];

        $levelIds = SchoolLevel::pluck('id', 'code');

        foreach ($structure as $entry) {
            $code = match ($entry['level']) {
                'Nursery' => 'nursery',
                'Primary' => 'primary',
                default => 'secondary',
            };
            // section is NOT NULL (default 'general') since
            // 2026_12_20_000005; passing null crashed the seeder.
            $section = match ($entry['level']) {
                'Junior Secondary' => 'junior',
                'Senior Secondary' => 'senior',
                default => 'general',
            };
            $class = SchoolClass::firstOrCreate(
                ['name' => $entry['name']],
                ['level' => $entry['level'], 'capacity' => 40, 'is_active' => true,
                 'school_level_id' => $levelIds[$code] ?? null, 'section' => $section],
            );

            foreach ($entry['arms'] as $arm) {
                $armName = str_contains($entry['level'], 'Senior')
                    ? $arm
                    : "{$entry['name']}{$arm}";

                // Secondary placement identity: JSS arms are General
                // inclination; SS defaults are inclination classes
                // (a school may register SS1 General instead/additionally).
                $identity = match (true) {
                    $section === 'junior' => ['arm' => $arm, 'inclination' => 'General'],
                    $section === 'senior' => ['arm' => null, 'inclination' => $arm],
                    default => ['arm' => null, 'inclination' => null],
                };
                Stream::firstOrCreate(
                    ['class_id' => $class->id, 'name' => $armName],
                    $identity + ['capacity' => 40, 'is_active' => true],
                );
            }
        }

        $this->command?->info('Seeded default Nigerian class structure (Nursery–SS3) with arms/streams.');
    }
}
