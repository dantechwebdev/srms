<?php

namespace App\Services\ReportStudio;

use Illuminate\Validation\ValidationException;

/**
 * Structured report-card design schema: component registry, stable field
 * bindings and server-side validation/sanitisation. The editor is NOT a
 * free canvas and designs carry no arbitrary expressions — custom text
 * may only reference whitelisted {{binding}} tokens, subject-table
 * columns come from a fixed list, and every style value is bounded.
 */
class ReportDesign
{
    /** type => [label, mandatory, premium, default props] */
    public const COMPONENTS = [
        'school_header' => ['School Header', true, false, ['show_address' => true, 'show_phone' => true, 'title' => 'Report Card']],
        'logo' => ['Logo', false, false, ['size' => 64]],
        'motto' => ['Motto', false, false, []],
        'student_identity' => ['Student Identity', true, false, ['show_admission' => true, 'show_gender' => false, 'show_dob' => false]],
        'photo' => ['Photo', false, false, ['size' => 84, 'shape' => 'rounded']],
        'session_term' => ['Session / Term', true, false, ['show_next_term' => true]],
        'subject_results' => ['Subject Results Table', true, false, [
            'columns' => ['subject', 'ca', 'exam', 'total', 'grade', 'remark'],
            'column_widths' => [], 'row_height' => 28, 'show_components' => true,
        ]],
        'grading_legend' => ['Grading Legend', false, false, []],
        'attendance' => ['Attendance', false, false, []],
        'behaviour' => ['Behavioural / Psychomotor', false, false, ['domains' => ['behavioural', 'psychomotor']]],
        'teacher_remarks' => ['Teacher Remarks', false, false, ['label' => 'Class Teacher Remark']],
        'principal_remarks' => ['Principal Remarks', false, false, ['label' => 'Principal Remark']],
        'signatures' => ['Signatures', false, false, ['show_teacher' => true, 'show_principal' => true]],
        'stamp' => ['Stamp', false, true, ['text' => '']],
        'promotion' => ['Promotion', false, false, []],
        'custom_text' => ['Custom Text', false, true, ['text' => '', 'binding' => null]],
        'divider' => ['Divider', false, false, ['thickness' => 1]],
        'footer' => ['Footer', false, false, ['show_hash' => true, 'show_generated' => true]],
    ];

    /** Stable data bindings available to custom text (no expressions). */
    public const BINDINGS = [
        'school.name', 'school.motto', 'school.address', 'school.phone',
        'student.full_name', 'student.admission_number', 'student.class',
        'student.stream', 'student.arm', 'student.inclination',
        'session.academic_session', 'session.term_name', 'session.name',
        'results.mean_grade', 'results.avg_score', 'results.total_score',
        'results.position', 'results.class_size',
        'attendance.present', 'attendance.absent', 'attendance.percentage',
        'promotion', 'next_term_resumption',
    ];

    public const TABLE_COLUMNS = [
        'subject' => 'Subject', 'code' => 'Code', 'ca' => 'CA', 'exam' => 'Exam',
        'total' => 'Total', 'max' => 'Max', 'percentage' => '%', 'grade' => 'Grade',
        'points' => 'Points', 'remark' => 'Grade Remark',
        'teacher_remark' => 'Teacher Remark',
    ];

    public const PAGE_SIZES = ['A4', 'A5', 'Letter'];
    public const ORIENTATIONS = ['portrait', 'landscape'];
    public const FONTS = ['Helvetica', 'Georgia', 'Times', 'Verdana'];

    public static function component(string $type, array $props = [], array $style = []): array
    {
        return [
            'id' => $type.'_'.substr(md5($type.json_encode($props).microtime(true)), 0, 6),
            'type' => $type,
            'visible' => true,
            'props' => array_merge(self::COMPONENTS[$type][3] ?? [], $props),
            'style' => array_merge([
                'align' => 'left', 'padding' => 12, 'border' => 'none',
                'background' => '', 'color' => '', 'font_size' => 13, 'width' => 100,
            ], $style),
        ];
    }

    /** Validate + sanitise a design; returns the clean design. */
    public static function validate(array $design, bool $premiumAllowed = true): array
    {
        $errors = [];
        $page = is_array($design['page'] ?? null) ? $design['page'] : [];
        $theme = is_array($design['theme'] ?? null) ? $design['theme'] : [];
        $components = is_array($design['components'] ?? null) ? $design['components'] : [];
        if ($components === []) {
            $errors['design'] = 'A design needs at least one component.';
        }
        if (count($components) > 40) {
            $errors['design'] = 'A design may contain at most 40 components.';
        }

        $clean = [];
        $seenMandatory = [];
        foreach ($components as $i => $component) {
            $type = is_array($component) ? ($component['type'] ?? null) : null;
            if (! is_string($type) || ! isset(self::COMPONENTS[$type])) {
                $errors["components.{$i}"] = 'Unknown component type.';
                continue;
            }
            [, $mandatory, $premium, $defaults] = self::COMPONENTS[$type];
            $visible = (bool) ($component['visible'] ?? true);
            if ($mandatory && ! $visible) {
                $errors["components.{$i}"] = self::COMPONENTS[$type][0].' is mandatory and cannot be hidden.';
            }
            if ($premium && $visible && ! $premiumAllowed) {
                $errors["components.{$i}"] = self::COMPONENTS[$type][0].' is a premium component.';
            }
            if ($mandatory) {
                $seenMandatory[$type] = true;
            }
            $props = self::sanitizeProps($type, is_array($component['props'] ?? null)
                ? $component['props'] : [], $defaults, $errors, $i);
            $clean[] = [
                'id' => preg_match('/^[a-z0-9_\-]{1,64}$/i', (string) ($component['id'] ?? ''))
                    ? $component['id'] : $type.'_'.$i,
                'type' => $type,
                'visible' => $visible,
                'props' => $props,
                'style' => self::sanitizeStyle(is_array($component['style'] ?? null)
                    ? $component['style'] : []),
            ];
        }
        foreach (self::COMPONENTS as $type => [$label, $mandatory]) {
            if ($mandatory && empty($seenMandatory[$type])) {
                $errors['design'] = "Mandatory component missing: {$label}.";
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'page' => [
                'size' => in_array($page['size'] ?? 'A4', self::PAGE_SIZES, true) ? $page['size'] : 'A4',
                'orientation' => in_array($page['orientation'] ?? 'portrait', self::ORIENTATIONS, true)
                    ? $page['orientation'] : 'portrait',
                'margin' => max(0, min(48, (int) ($page['margin'] ?? 24))),
            ],
            'theme' => [
                'primary' => self::color($theme['primary'] ?? '#1d4ed8', '#1d4ed8'),
                'accent' => self::color($theme['accent'] ?? '#0f766e', '#0f766e'),
                'text' => self::color($theme['text'] ?? '#0f172a', '#0f172a'),
                'font' => in_array($theme['font'] ?? 'Helvetica', self::FONTS, true) ? $theme['font'] : 'Helvetica',
                'base_size' => max(10, min(18, (int) ($theme['base_size'] ?? 13))),
            ],
            'components' => $clean,
        ];
    }

    private static function sanitizeProps(string $type, array $props, array $defaults,
        array &$errors, int $i): array
    {
        $out = $defaults;
        foreach ($props as $key => $value) {
            if (! array_key_exists($key, $defaults)) {
                continue; // unknown props are dropped, never stored
            }
            $out[$key] = match (true) {
                is_bool($defaults[$key]) => (bool) $value,
                is_int($defaults[$key]) => max(0, min(400, (int) $value)),
                is_array($defaults[$key]) => is_array($value) ? array_values($value) : $defaults[$key],
                default => mb_substr(trim((string) $value), 0, 500),
            };
        }
        if ($type === 'subject_results') {
            $columns = array_values(array_intersect(
                array_map('strval', $out['columns'] ?? []), array_keys(self::TABLE_COLUMNS)));
            if (! in_array('subject', $columns, true)) {
                array_unshift($columns, 'subject');
            }
            $out['columns'] = $columns;
            $widths = [];
            foreach ((array) ($out['column_widths'] ?? []) as $col => $width) {
                if (isset(self::TABLE_COLUMNS[$col])) {
                    $widths[$col] = max(4, min(70, (int) $width));
                }
            }
            $out['column_widths'] = $widths;
            $out['row_height'] = max(18, min(64, (int) ($out['row_height'] ?? 28)));
        }
        if ($type === 'custom_text') {
            $binding = $out['binding'] ?? null;
            if ($binding !== null && $binding !== ''
                && ! in_array($binding, self::BINDINGS, true)) {
                $errors["components.{$i}.binding"] = 'Unknown field binding.';
            }
            // Only whitelisted {{binding}} tokens may appear in text.
            preg_match_all('/\{\{\s*([a-z0-9_.]+)\s*\}\}/i', (string) ($out['text'] ?? ''), $m);
            foreach ($m[1] as $token) {
                if (! in_array($token, self::BINDINGS, true)) {
                    $errors["components.{$i}.text"] = "Unknown field binding: {$token}.";
                }
            }
            if (str_contains((string) ($out['text'] ?? ''), '{{')
                && preg_match('/\{\{[^}]*[()+\-*\/<>]/', (string) $out['text'])) {
                $errors["components.{$i}.text"] = 'Expressions are not allowed in custom text.';
            }
        }
        if ($type === 'photo') {
            $out['shape'] = in_array($out['shape'] ?? 'rounded', ['rounded', 'square', 'circle'], true)
                ? $out['shape'] : 'rounded';
            $out['size'] = max(40, min(180, (int) ($out['size'] ?? 84)));
        }
        if ($type === 'behaviour') {
            $out['domains'] = array_values(array_intersect(
                array_map('strval', (array) $out['domains']), ['behavioural', 'psychomotor']));
        }

        return $out;
    }

    private static function sanitizeStyle(array $style): array
    {
        return [
            'align' => in_array($style['align'] ?? 'left', ['left', 'center', 'right'], true)
                ? $style['align'] : 'left',
            'padding' => max(0, min(48, (int) ($style['padding'] ?? 12))),
            'border' => in_array($style['border'] ?? 'none', ['none', 'solid', 'dashed', 'double'], true)
                ? $style['border'] : 'none',
            'background' => self::color($style['background'] ?? '', ''),
            'color' => self::color($style['color'] ?? '', ''),
            'font_size' => max(9, min(28, (int) ($style['font_size'] ?? 13))),
            'width' => max(20, min(100, (int) ($style['width'] ?? 100))),
        ];
    }

    public static function color(mixed $value, string $fallback): string
    {
        $value = trim((string) $value);

        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : $fallback;
    }

    /** Quick-personalization schema (free tier). */
    public static function validatePersonalization(array $input): array
    {
        $text = fn ($key, $max = 200) => mb_substr(trim((string) ($input[$key] ?? '')), 0, $max);
        $sections = is_array($input['sections'] ?? null) ? $input['sections'] : [];

        return [
            'logo_path' => $text('logo_path', 500) ?: null,
            'header_title' => $text('header_title', 120),
            'header_subtitle' => $text('header_subtitle', 200),
            'footer_text' => $text('footer_text', 300),
            'primary_color' => self::color($input['primary_color'] ?? '', ''),
            'accent_color' => self::color($input['accent_color'] ?? '', ''),
            'teacher_signature_name' => $text('teacher_signature_name', 120),
            'teacher_signature_title' => $text('teacher_signature_title', 120) ?: 'Class Teacher',
            'principal_signature_name' => $text('principal_signature_name', 120),
            'principal_signature_title' => $text('principal_signature_title', 120) ?: 'Principal',
            'stamp_text' => $text('stamp_text', 160),
            'show_photo' => (bool) ($input['show_photo'] ?? true),
            'show_stamp' => (bool) ($input['show_stamp'] ?? true),
            'orientation' => in_array($input['orientation'] ?? null, self::ORIENTATIONS, true)
                ? $input['orientation'] : null,
            'sections' => array_map(fn ($v) => (bool) $v, array_intersect_key(
                $sections, array_flip(array_keys(self::COMPONENTS)))),
        ];
    }

    /** Apply quick personalization onto a design copy (never mutates input). */
    public static function applyPersonalization(array $design, ?array $personalization): array
    {
        if (! $personalization) {
            return $design;
        }
        $p = self::validatePersonalization($personalization);
        if ($p['primary_color']) {
            $design['theme']['primary'] = $p['primary_color'];
        }
        if ($p['accent_color']) {
            $design['theme']['accent'] = $p['accent_color'];
        }
        if ($p['orientation']) {
            $design['page']['orientation'] = $p['orientation'];
        }
        foreach ($design['components'] as &$component) {
            $type = $component['type'];
            if (isset($p['sections'][$type])
                && ! self::COMPONENTS[$type][1]) {
                $component['visible'] = $p['sections'][$type];
            }
            if ($type === 'photo' && ! $p['show_photo']) {
                $component['visible'] = false;
            }
            if ($type === 'stamp' && ! $p['show_stamp']) {
                $component['visible'] = false;
            }
            if ($type === 'school_header' && $p['header_title'] !== '') {
                $component['props']['title'] = $p['header_title'];
            }
        }
        unset($component);
        // Quick personalization includes the school stamp on every plan:
        // if the design has no stamp section yet, add one before the
        // footer so the stamp text actually appears once stamped.
        if ($p['show_stamp'] && $p['stamp_text'] !== ''
            && ! collect($design['components'])->contains('type', 'stamp')) {
            $stamp = self::component('stamp', ['text' => $p['stamp_text']],
                ['align' => 'right']);
            $footerIndex = collect($design['components'])
                ->search(fn ($c) => $c['type'] === 'footer');
            if ($footerIndex === false) {
                $design['components'][] = $stamp;
            } else {
                array_splice($design['components'], $footerIndex, 0, [$stamp]);
            }
        }
        $design['personalization'] = $p;

        return $design;
    }
}
