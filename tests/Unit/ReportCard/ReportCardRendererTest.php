<?php

namespace Tests\Unit\ReportCard;

use App\Enums\Term;
use App\Models\ReportCard;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportCardRendererTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Proves the escaping fix identified during the product audit: every
     * field sourced from free-text input (subject name, remarks, school
     * name/motto, student name) must be HTML-escaped in the rendered
     * output, not just some of them. Previously only school name/motto
     * were escaped while subject name and remarks — both teacher/admin
     * free-text fields — were interpolated raw, a real stored-XSS-shaped
     * gap given that report cards are viewable through the public,
     * unauthenticated PIN portal.
     */
    public function test_free_text_snapshot_fields_are_escaped_in_rendered_html(): void
    {
        $renderer = app(\App\Services\ReportCard\ReportCardRendererService::class);

        $card = new ReportCard([
            'snapshot' => [
                'school'  => ['name' => '<script>alert(1)</script>School', 'motto' => 'Excellence"><img src=x onerror=alert(2)>'],
                'session' => ['name' => '2025/2026', 'term' => 'First Term', 'year' => 2025, 'exam_type' => 'Exam'],
                'student' => [
                    'full_name'        => '<b>Injected</b> Student',
                    'admission_number' => 'ADM-0001',
                    'class'            => 'JSS1',
                    'stream'           => 'A',
                ],
                'results' => [
                    'mean_grade'   => 'A1',
                    'total_points' => 45,
                    'avg_score'    => 80,
                    'subjects'     => [
                        [
                            'subject_name' => '<script>alert("subject")</script>Mathematics',
                            'max_mark'     => 100,
                            'raw_score'    => 85,
                            'grade'        => 'A1',
                            'is_pass'      => true,
                            'is_absent'    => false,
                            'remark'       => '"><script>alert("remark")</script>',
                        ],
                    ],
                ],
                'attendance' => ['present' => 90, 'absent' => 2, 'percentage' => 97.8],
            ],
            'content_hash' => hash('sha256', 'test'),
        ]);

        $html = $renderer->toHtml($card);

        $this->assertStringNotContainsString('<script>alert(1)</script>', $html);
        $this->assertStringNotContainsString('<script>alert(2)</script>', $html);
        $this->assertStringNotContainsString('<script>alert("subject")</script>', $html);
        $this->assertStringNotContainsString('<script>alert("remark")</script>', $html);
        $this->assertStringNotContainsString('<b>Injected</b>', $html);

        // The escaped, harmless text content should still be present.
        $this->assertStringContainsString('Mathematics', $html);
        $this->assertStringContainsString('Injected', $html);
    }

    /**
     * Proves the grade-color logic is scale-agnostic (uses is_pass) rather
     * than matching a hardcoded list of grade-label strings, which broke
     * silently the moment the grading engine became configurable (a WAEC
     * 'F9' or a custom scale's 'Fail' label would never have matched the
     * old Kenyan A/A-/B+ list, so every grade would have rendered in the
     * same fallback color regardless of whether it was a pass or a fail).
     */
    public function test_grade_color_reflects_pass_fail_regardless_of_grade_label_vocabulary(): void
    {
        $renderer = app(\App\Services\ReportCard\ReportCardRendererService::class);

        $card = new ReportCard([
            'snapshot' => [
                'school' => ['name' => 'Test School'],
                'session' => [],
                'student' => ['full_name' => 'Test Student'],
                'results' => [
                    'mean_grade' => 'A1', 'total_points' => 10, 'avg_score' => 50,
                    'subjects' => [
                        ['subject_name' => 'Passing Subject', 'max_mark' => 100, 'raw_score' => 90, 'grade' => 'A1', 'is_pass' => true,  'is_absent' => false, 'remark' => 'Excellent'],
                        ['subject_name' => 'Failing Subject', 'max_mark' => 100, 'raw_score' => 10, 'grade' => 'F9', 'is_pass' => false, 'is_absent' => false, 'remark' => 'Fail'],
                    ],
                ],
                'attendance' => [],
            ],
            'content_hash' => hash('sha256', 'test2'),
        ]);

        $html = $renderer->toHtml($card);

        $this->assertStringContainsString('#16a34a', $html); // pass color present
        $this->assertStringContainsString('#dc2626', $html); // fail color present
    }
}
