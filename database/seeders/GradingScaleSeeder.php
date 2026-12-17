<?php

namespace Database\Seeders;

use App\Models\GradeBand;
use App\Models\GradingScale;
use App\Services\GradingService;
use Illuminate\Database\Seeder;

/**
 * Seeds a default WAEC-style 9-point grading scale (A1 highest to F9
 * lowest) as the active scale for a fresh installation. This replaces the
 * hardcoded 12-point KCSE scale that used to live directly in
 * GradingService's PHP code — a school can define an entirely different
 * scale (a simple 5-point scale, a 100-point raw-score display, etc.) via
 * the admin Settings UI without any code change; this seeder only supplies
 * a sensible starting point.
 */
class GradingScaleSeeder extends Seeder
{
    public function run(): void
    {
        $scale = GradingScale::firstOrCreate(
            ['name' => 'WAEC 9-Point'],
            ['is_active' => true],
        );

        // Seed a default only when no scale is active. Re-running db:seed
        // must never deactivate a scale that an administrator deliberately
        // selected in Settings.
        if (! GradingScale::active()->exists()) {
            $scale->update(['is_active' => true]);
        }

        $bands = [
            ['min' => 75, 'max' => 100, 'grade' => 'A1', 'point' => 9, 'desc' => 'Excellent',       'pass' => true],
            ['min' => 70, 'max' => 74,  'grade' => 'B2', 'point' => 8, 'desc' => 'Very Good',        'pass' => true],
            ['min' => 65, 'max' => 69,  'grade' => 'B3', 'point' => 7, 'desc' => 'Good',              'pass' => true],
            ['min' => 60, 'max' => 64,  'grade' => 'C4', 'point' => 6, 'desc' => 'Credit',            'pass' => true],
            ['min' => 55, 'max' => 59,  'grade' => 'C5', 'point' => 5, 'desc' => 'Credit',            'pass' => true],
            ['min' => 50, 'max' => 54,  'grade' => 'C6', 'point' => 4, 'desc' => 'Credit',            'pass' => true],
            ['min' => 45, 'max' => 49,  'grade' => 'D7', 'point' => 3, 'desc' => 'Pass',              'pass' => true],
            ['min' => 40, 'max' => 44,  'grade' => 'E8', 'point' => 2, 'desc' => 'Pass',              'pass' => true],
            ['min' => 0,  'max' => 39,  'grade' => 'F9', 'point' => 1, 'desc' => 'Fail',              'pass' => false],
        ];

        foreach ($bands as $band) {
            GradeBand::firstOrCreate(
                [
                    'grading_scale_id' => $scale->id,
                    'min_score'        => $band['min'],
                ],
                [
                    'max_score'   => $band['max'],
                    'grade'       => $band['grade'],
                    'grade_point' => $band['point'],
                    'description' => $band['desc'],
                    'is_pass'     => $band['pass'],
                ],
            );
        }

        GradingService::forgetCache();

        $this->command?->info("Seeded default grading scale '{$scale->name}' with " . count($bands) . ' bands.');
    }
}
