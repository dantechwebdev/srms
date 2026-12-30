<?php

namespace App\Services\ReportStudio;

/**
 * System report-card designs. Each module gets structurally distinct
 * templates (component sets, order, table columns, orientation and
 * typography differ — not mere colour variants): Nursery is
 * developmental/observation-led with no ranking language, Primary is a
 * classic pupil report with affective domains, Secondary is an academic
 * transcript-style card with arm/inclination identity and grade legend.
 */
class ReportTemplateCatalogue
{
    /** @return array<int, array> catalogue entries for one module code */
    public static function forModule(string $moduleCode): array
    {
        return array_values(array_filter(self::all(),
            fn ($t) => $t['module_code'] === $moduleCode));
    }

    public static function find(string $systemKey): ?array
    {
        foreach (self::all() as $entry) {
            if ($entry['system_key'] === $systemKey) {
                return $entry;
            }
        }

        return null;
    }

    /** Gallery tags per system design: classes, reporting type. */
    public static function tags(string $systemKey): array
    {
        return match ($systemKey) {
            'nursery_garden' => ['classes' => 'Crèche – Nursery 2', 'report_type' => 'Developmental / termly'],
            'nursery_rainbow' => ['classes' => 'Nursery 1 – KG', 'report_type' => 'Developmental / celebration'],
            'nursery_observations' => ['classes' => 'Crèche – KG', 'report_type' => 'Observation / milestones'],
            'primary_classic' => ['classes' => 'Primary 1 – 6', 'report_type' => 'Terminal / CA + exam'],
            'primary_crest' => ['classes' => 'Primary 1 – 6', 'report_type' => 'Terminal / formal'],
            'primary_progress' => ['classes' => 'Primary 1 – 3', 'report_type' => 'Mid-term progress'],
            'secondary_academic' => ['classes' => 'JSS1 – SS3', 'report_type' => 'Terminal / CA + exam'],
            'secondary_transcript' => ['classes' => 'SS1 – SS3', 'report_type' => 'Transcript / official'],
            'secondary_broadsheet' => ['classes' => 'JSS1 – SS3', 'report_type' => 'Terminal / compact'],
            default => ['classes' => '', 'report_type' => 'Terminal'],
        };
    }

    public static function categories(): array
    {
        return [
            ['code' => 'nursery', 'label' => 'Nursery', 'blurb' => 'Developmental, observation-led reports. No ranking.'],
            ['code' => 'primary', 'label' => 'Primary', 'blurb' => 'Pupil reports with CA/exam, affective domains and promotion.'],
            ['code' => 'secondary', 'label' => 'Secondary', 'blurb' => 'Academic reports with arm, inclination and grade legend.'],
        ];
    }

    public static function all(): array
    {
        $c = fn (string $type, array $props = [], array $style = []) =>
            ReportDesign::component($type, $props, $style);

        return [
            [
                'system_key' => 'nursery_garden', 'module_code' => 'nursery',
                'name' => 'Nursery Garden', 'tier' => 'free',
                'description' => 'Warm developmental report: identity, learning areas, behaviour and teacher remarks. No ranking.',
                'design' => [
                    'page' => ['size' => 'A4', 'orientation' => 'portrait', 'margin' => 28],
                    'theme' => ['primary' => '#15803d', 'accent' => '#f59e0b', 'text' => '#1c1917', 'font' => 'Verdana', 'base_size' => 14],
                    'components' => [
                        $c('logo', ['size' => 72], ['align' => 'center', 'padding' => 4]),
                        $c('school_header', ['title' => 'Nursery Progress Report'], ['align' => 'center', 'font_size' => 20]),
                        $c('motto', [], ['align' => 'center']),
                        $c('photo', ['size' => 110, 'shape' => 'circle'], ['align' => 'center']),
                        $c('student_identity', ['show_admission' => true], ['background' => '#f0fdf4', 'border' => 'dashed', 'padding' => 16]),
                        $c('session_term', [], ['align' => 'center']),
                        $c('subject_results', ['columns' => ['subject', 'grade', 'teacher_remark'], 'row_height' => 34], ['padding' => 8]),
                        $c('behaviour', [], ['background' => '#fffbeb', 'padding' => 16]),
                        $c('attendance', [], ['padding' => 8]),
                        $c('teacher_remarks', ['label' => 'Class Teacher Remark'], ['border' => 'dashed', 'padding' => 16]),
                        $c('principal_remarks', ['label' => 'Head of Nursery Remark'], ['padding' => 12]),
                        $c('signatures'),
                        $c('footer'),
                    ],
                ],
            ],
            [
                'system_key' => 'nursery_rainbow', 'module_code' => 'nursery',
                'name' => 'Nursery Rainbow', 'tier' => 'premium',
                'description' => 'Landscape celebration layout with stamp, custom message and large photo.',
                'design' => [
                    'page' => ['size' => 'A4', 'orientation' => 'landscape', 'margin' => 24],
                    'theme' => ['primary' => '#7c3aed', 'accent' => '#ec4899', 'text' => '#292524', 'font' => 'Georgia', 'base_size' => 14],
                    'components' => [
                        $c('school_header', ['title' => 'My Term Report'], ['align' => 'left', 'font_size' => 24, 'background' => '#f5f3ff']),
                        $c('student_identity', [], ['width' => 70]),
                        $c('photo', ['size' => 140, 'shape' => 'rounded'], ['align' => 'right']),
                        $c('session_term'),
                        $c('divider', ['thickness' => 3]),
                        $c('subject_results', ['columns' => ['subject', 'grade', 'remark', 'teacher_remark'], 'row_height' => 32]),
                        $c('behaviour', [], ['background' => '#fdf2f8']),
                        $c('custom_text', ['text' => 'Well done, {{student.full_name}}!'], ['align' => 'center', 'font_size' => 18]),
                        $c('teacher_remarks'),
                        $c('attendance'),
                        $c('signatures'),
                        $c('stamp'),
                        $c('footer'),
                    ],
                ],
            ],
            [
                'system_key' => 'primary_classic', 'module_code' => 'primary',
                'name' => 'Primary Classic', 'tier' => 'free',
                'description' => 'Standard pupil report: CA/exam table, affective domains, attendance, promotion.',
                'design' => [
                    'page' => ['size' => 'A4', 'orientation' => 'portrait', 'margin' => 24],
                    'theme' => ['primary' => '#1d4ed8', 'accent' => '#0f766e', 'text' => '#0f172a', 'font' => 'Helvetica', 'base_size' => 13],
                    'components' => [
                        $c('school_header', ['title' => 'Primary School Report Card'], ['align' => 'center', 'background' => '#eff6ff']),
                        $c('motto', [], ['align' => 'center']),
                        $c('student_identity'),
                        $c('photo', ['size' => 84], ['align' => 'right']),
                        $c('session_term'),
                        $c('subject_results', ['columns' => ['subject', 'ca', 'exam', 'total', 'grade', 'teacher_remark']]),
                        $c('grading_legend'),
                        $c('behaviour'),
                        $c('attendance'),
                        $c('teacher_remarks'),
                        $c('principal_remarks', ['label' => 'Head Teacher Remark']),
                        $c('promotion'),
                        $c('signatures'),
                        $c('footer'),
                    ],
                ],
            ],
            [
                'system_key' => 'primary_crest', 'module_code' => 'primary',
                'name' => 'Primary Crest', 'tier' => 'premium',
                'description' => 'Formal crest layout: logo-led header, percentage/points columns, stamp and custom motto line.',
                'design' => [
                    'page' => ['size' => 'A4', 'orientation' => 'portrait', 'margin' => 20],
                    'theme' => ['primary' => '#7f1d1d', 'accent' => '#b45309', 'text' => '#1c1917', 'font' => 'Georgia', 'base_size' => 13],
                    'components' => [
                        $c('logo', ['size' => 88], ['align' => 'center']),
                        $c('school_header', ['title' => 'Terminal Report'], ['align' => 'center', 'font_size' => 22, 'border' => 'double']),
                        $c('custom_text', ['text' => '{{school.motto}}'], ['align' => 'center', 'font_size' => 12]),
                        $c('student_identity', ['show_gender' => true], ['background' => '#fef2f2', 'border' => 'solid']),
                        $c('session_term'),
                        $c('photo', ['size' => 96, 'shape' => 'square'], ['align' => 'right']),
                        $c('subject_results', ['columns' => ['subject', 'ca', 'exam', 'total', 'percentage', 'grade', 'points', 'teacher_remark'], 'row_height' => 30]),
                        $c('grading_legend'),
                        $c('attendance'),
                        $c('behaviour'),
                        $c('teacher_remarks'),
                        $c('principal_remarks', ['label' => 'Head Teacher Remark']),
                        $c('promotion'),
                        $c('signatures'),
                        $c('stamp'),
                        $c('footer'),
                    ],
                ],
            ],
            [
                'system_key' => 'secondary_academic', 'module_code' => 'secondary',
                'name' => 'Secondary Academic', 'tier' => 'free',
                'description' => 'Academic report for JSS/SSS: arm and inclination identity, full results table, position summary.',
                'design' => [
                    'page' => ['size' => 'A4', 'orientation' => 'portrait', 'margin' => 22],
                    'theme' => ['primary' => '#111827', 'accent' => '#2563eb', 'text' => '#111827', 'font' => 'Helvetica', 'base_size' => 12],
                    'components' => [
                        $c('school_header', ['title' => 'Student Report Card'], ['background' => '#f8fafc', 'border' => 'solid']),
                        $c('student_identity', ['show_gender' => true]),
                        $c('photo', ['size' => 80, 'shape' => 'square'], ['align' => 'right']),
                        $c('session_term'),
                        $c('subject_results', ['columns' => ['subject', 'ca', 'exam', 'total', 'grade', 'teacher_remark']]),
                        $c('grading_legend'),
                        $c('attendance'),
                        $c('behaviour'),
                        $c('teacher_remarks', ['label' => 'Form Teacher Remark']),
                        $c('principal_remarks'),
                        $c('promotion'),
                        $c('signatures', ['show_teacher' => true, 'show_principal' => true]),
                        $c('footer'),
                    ],
                ],
            ],
            [
                'system_key' => 'secondary_transcript', 'module_code' => 'secondary',
                'name' => 'Secondary Transcript', 'tier' => 'premium',
                'description' => 'Landscape transcript layout with points, teacher remarks per subject, stamp and verification line.',
                'design' => [
                    'page' => ['size' => 'A4', 'orientation' => 'landscape', 'margin' => 20],
                    'theme' => ['primary' => '#0f172a', 'accent' => '#b45309', 'text' => '#0f172a', 'font' => 'Times', 'base_size' => 12],
                    'components' => [
                        $c('logo', ['size' => 56], ['align' => 'left', 'padding' => 2]),
                        $c('school_header', ['title' => 'Official Terminal Transcript'], ['align' => 'center', 'font_size' => 20]),
                        $c('divider', ['thickness' => 2]),
                        $c('student_identity', ['show_gender' => true, 'show_dob' => true], ['background' => '#f8fafc']),
                        $c('session_term'),
                        $c('subject_results', ['columns' => ['subject', 'code', 'ca', 'exam', 'total', 'max', 'percentage', 'grade', 'points', 'teacher_remark'], 'row_height' => 26]),
                        $c('grading_legend'),
                        $c('custom_text', ['text' => 'Average: {{results.avg_score}}% · Position: {{results.position}} of {{results.class_size}}'], ['align' => 'center']),
                        $c('attendance'),
                        $c('teacher_remarks', ['label' => 'Form Teacher Remark']),
                        $c('principal_remarks'),
                        $c('promotion'),
                        $c('signatures'),
                        $c('stamp'),
                        $c('footer'),
                    ],
                ],
            ],

            [
                'system_key' => 'nursery_observations', 'module_code' => 'nursery',
                'name' => 'Nursery Observations', 'tier' => 'free',
                'description' => 'Observation-first A5 card: behaviour and milestones lead, compact learning-area table.',
                'design' => [
                    'page' => ['size' => 'A5', 'orientation' => 'portrait', 'margin' => 18],
                    'theme' => ['primary' => '#0e7490', 'accent' => '#65a30d', 'text' => '#164e63', 'font' => 'Verdana', 'base_size' => 12],
                    'components' => [
                        $c('school_header', ['title' => 'Observation Report'], ['background' => '#ecfeff']),
                        $c('student_identity'),
                        $c('session_term'),
                        $c('behaviour', [], ['border' => 'solid', 'padding' => 14]),
                        $c('subject_results', ['columns' => ['subject', 'teacher_remark'], 'row_height' => 30]),
                        $c('teacher_remarks', ['label' => 'Teacher Observation']),
                        $c('attendance'),
                        $c('signatures', ['show_principal' => false]),
                        $c('footer'),
                    ],
                ],
            ],
            [
                'system_key' => 'primary_progress', 'module_code' => 'primary',
                'name' => 'Primary Progress', 'tier' => 'free',
                'description' => 'Compact mid-term progress slip: totals and grades only, landscape A5.',
                'design' => [
                    'page' => ['size' => 'A5', 'orientation' => 'landscape', 'margin' => 16],
                    'theme' => ['primary' => '#0369a1', 'accent' => '#ea580c', 'text' => '#0c4a6e', 'font' => 'Helvetica', 'base_size' => 12],
                    'components' => [
                        $c('school_header', ['title' => 'Mid-Term Progress Report'], ['align' => 'center']),
                        $c('student_identity'),
                        $c('session_term', ['show_next_term' => false]),
                        $c('subject_results', ['columns' => ['subject', 'total', 'percentage', 'grade'], 'row_height' => 24]),
                        $c('attendance'),
                        $c('teacher_remarks'),
                        $c('signatures', ['show_principal' => false]),
                        $c('footer', ['show_hash' => false]),
                    ],
                ],
            ],
            [
                'system_key' => 'secondary_broadsheet', 'module_code' => 'secondary',
                'name' => 'Secondary Broadsheet', 'tier' => 'premium',
                'description' => 'Dense broadsheet-style card: code-led table, points and position, minimal chrome.',
                'design' => [
                    'page' => ['size' => 'A4', 'orientation' => 'landscape', 'margin' => 14],
                    'theme' => ['primary' => '#334155', 'accent' => '#0f766e', 'text' => '#0f172a', 'font' => 'Verdana', 'base_size' => 11],
                    'components' => [
                        $c('school_header', ['title' => 'Terminal Broadsheet Report', 'show_phone' => false], ['font_size' => 16]),
                        $c('student_identity', ['show_gender' => false]),
                        $c('session_term', ['show_next_term' => false]),
                        $c('subject_results', ['columns' => ['code', 'subject', 'ca', 'exam', 'total', 'grade', 'points'], 'row_height' => 22, 'show_components' => false]),
                        $c('grading_legend'),
                        $c('promotion'),
                        $c('signatures'),
                        $c('stamp'),
                        $c('footer'),
                    ],
                ],
            ],
        ];
    }
}