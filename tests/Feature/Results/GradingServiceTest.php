<?php

namespace Tests\Feature\Results;

use App\Services\GradingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GradingServiceTest extends TestCase
{
    use RefreshDatabase;

    private GradingService $grading;

    protected function setUp(): void
    {
        parent::setUp();

        // GradingService now reads the active GradingScale/GradeBand rows
        // from the database rather than a hardcoded 12-point KCSE scale —
        // seed a WAEC-style 9-point scale here so this test exercises the
        // same configurable mechanism a real installation uses (see
        // database/seeders/GradingScaleSeeder for the shipped default).
        $scale = \App\Models\GradingScale::create(['name' => 'WAEC 9-Point', 'is_active' => true]);

        foreach ([
            ['min' => 75, 'max' => 100, 'grade' => 'A1', 'point' => 9, 'desc' => 'Excellent', 'pass' => true],
            ['min' => 70, 'max' => 74,  'grade' => 'B2', 'point' => 8, 'desc' => 'Very Good',  'pass' => true],
            ['min' => 65, 'max' => 69,  'grade' => 'B3', 'point' => 7, 'desc' => 'Good',        'pass' => true],
            ['min' => 60, 'max' => 64,  'grade' => 'C4', 'point' => 6, 'desc' => 'Credit',      'pass' => true],
            ['min' => 55, 'max' => 59,  'grade' => 'C5', 'point' => 5, 'desc' => 'Credit',      'pass' => true],
            ['min' => 50, 'max' => 54,  'grade' => 'C6', 'point' => 4, 'desc' => 'Credit',      'pass' => true],
            ['min' => 45, 'max' => 49,  'grade' => 'D7', 'point' => 3, 'desc' => 'Pass',        'pass' => true],
            ['min' => 40, 'max' => 44,  'grade' => 'E8', 'point' => 2, 'desc' => 'Pass',        'pass' => true],
            ['min' => 0,  'max' => 39,  'grade' => 'F9', 'point' => 1, 'desc' => 'Fail',        'pass' => false],
        ] as $band) {
            \App\Models\GradeBand::create([
                'grading_scale_id' => $scale->id,
                'min_score'        => $band['min'],
                'max_score'        => $band['max'],
                'grade'            => $band['grade'],
                'grade_point'      => $band['point'],
                'description'      => $band['desc'],
                'is_pass'          => $band['pass'],
            ]);
        }

        GradingService::forgetCache();
        $this->grading = new GradingService();
    }

    public function test_grade_boundaries(): void
    {
        $this->assertEquals('A1', $this->grading->grade(80));
        $this->assertEquals('B2', $this->grading->grade(70));
        $this->assertEquals('B3', $this->grading->grade(65));
        $this->assertEquals('C6', $this->grading->grade(50));
        $this->assertEquals('D7', $this->grading->grade(45));
        $this->assertEquals('F9', $this->grading->grade(0));
    }

    public function test_normalise(): void
    {
        $this->assertEquals(75.0, $this->grading->normalise(75, 100));
        $this->assertEquals(50.0, $this->grading->normalise(40, 80));
        $this->assertEquals(0.0,  $this->grading->normalise(0, 100));
    }

    public function test_mean_grade_from_points(): void
    {
        $this->assertEquals('A1', $this->grading->meanGrade([9, 9, 9]));
        $this->assertEquals('C6', $this->grading->meanGrade([4, 4, 4]));
    }

    public function test_remark_reflects_active_scale_description(): void
    {
        $this->assertEquals('Excellent', $this->grading->remark(80));
        $this->assertEquals('Fail', $this->grading->remark(10));
    }

    public function test_throws_when_no_active_scale_configured(): void
    {
        \App\Models\GradeBand::query()->delete();
        \App\Models\GradingScale::query()->delete();
        GradingService::forgetCache();

        $this->expectException(\App\Exceptions\GradingException::class);
        (new GradingService())->grade(50);
    }

    public function test_a_different_school_configured_scale_changes_results(): void
    {
        // Proves the scale is genuinely data-driven: switching to a
        // different configured scale (a simple 5-point scale) changes
        // grade() output with no code change, which was impossible before
        // this rewrite.
        \App\Models\GradeBand::query()->delete();
        \App\Models\GradingScale::query()->delete();

        $scale = \App\Models\GradingScale::create(['name' => 'Simple 5-Point', 'is_active' => true]);
        foreach ([
            ['min' => 80, 'max' => 100, 'grade' => 'Distinction', 'point' => 5],
            ['min' => 60, 'max' => 79,  'grade' => 'Merit',       'point' => 4],
            ['min' => 40, 'max' => 59,  'grade' => 'Pass',        'point' => 3],
            ['min' => 0,  'max' => 39,  'grade' => 'Fail',        'point' => 1],
        ] as $band) {
            \App\Models\GradeBand::create([
                'grading_scale_id' => $scale->id,
                'min_score'        => $band['min'],
                'max_score'        => $band['max'],
                'grade'            => $band['grade'],
                'grade_point'      => $band['point'],
                'is_pass'          => $band['point'] > 1,
            ]);
        }
        GradingService::forgetCache();

        $this->assertEquals('Distinction', (new GradingService())->grade(85));
    }
}
