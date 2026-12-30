<?php

namespace App\Services\ReportStudio;

/**
 * Studio renderer: frozen design + frozen data snapshot -> print HTML.
 * Performs NO calculations and reads NO live data; every value comes
 * from the data provider's snapshot. Portrait/landscape, page size,
 * table pagination (repeating header, unbroken rows), long-name
 * wrapping and missing-score placeholders are handled in CSS/markup.
 */
class ReportStudioRenderer
{
    public function render(array $design, array $data, array $meta = []): string
    {
        $design = ReportDesign::validate($design, premiumAllowed: true);
        $theme = $design['theme'];
        $page = $design['page'];
        $font = match ($theme['font']) {
            'Georgia' => "Georgia, 'Times New Roman', serif",
            'Times' => "'Times New Roman', Times, serif",
            'Verdana' => 'Verdana, Geneva, sans-serif',
            default => "'Helvetica Neue', Helvetica, Arial, sans-serif",
        };
        $body = '';
        foreach ($design['components'] as $component) {
            if (! $component['visible']) {
                continue;
            }
            $body .= $this->component($component, $data, $theme, $meta);
        }
        $title = $this->esc(($data['student']['full_name'] ?? 'Report Card').' — Report Card');
        $margin = (int) $page['margin'];

        return <<<HTML
<!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$title}</title>
<style>
@page { size: {$page['size']} {$page['orientation']}; margin: {$margin}px; }
* { box-sizing: border-box; }
body { font-family: {$font}; color: {$theme['text']}; font-size: {$theme['base_size']}px; margin: 0; background: #fff; }
.rc { width: 100%; }
.rc table { width: 100%; border-collapse: collapse; table-layout: fixed; }
.rc thead { display: table-header-group; }
.rc tr { page-break-inside: avoid; }
.rc th, .rc td { word-wrap: break-word; overflow-wrap: anywhere; vertical-align: top; }
.rc .avoid-break { page-break-inside: avoid; }
@media print { body { margin: 0; } }
</style></head>
<body><div class="rc">{$body}</div></body></html>
HTML;
    }

    /** Multi-learner combined document: one card per page, no blank pages. */
    public function renderCombined(array $design, array $datasets, array $meta = []): string
    {
        $pages = [];
        foreach ($datasets as $data) {
            $html = $this->render($design, $data, $meta);
            // Extract body content of each single-card document.
            preg_match('/<div class="rc">(.*)<\/div><\/body>/s', $html, $m);
            $pages[] = '<div class="rc">'.($m[1] ?? '').'</div>';
        }
        $design = ReportDesign::validate($design, premiumAllowed: true);
        $page = $design['page'];
        $joined = implode('<div style="page-break-after: always;"></div>', $pages);

        return "<!DOCTYPE html><html lang=\"en\"><head><meta charset=\"UTF-8\">"
            ."<style>@page { size: {$page['size']} {$page['orientation']}; margin: {$page['margin']}px; }"
            .'body{margin:0;font-family:Helvetica,Arial,sans-serif}'
            .'.rc table{width:100%;border-collapse:collapse;table-layout:fixed}'
            .'.rc thead{display:table-header-group}.rc tr{page-break-inside:avoid}'
            .'.rc th,.rc td{word-wrap:break-word;overflow-wrap:anywhere;vertical-align:top}'
            ."</style></head><body>{$joined}</body></html>";
    }

    private function component(array $component, array $data, array $theme, array $meta): string
    {
        $type = $component['type'];
        $props = $component['props'];
        $style = $component['style'];
        $wrap = fn (string $inner) => '<section class="avoid-break" style="'
            .'text-align:'.$style['align'].';padding:'.$style['padding'].'px;'
            .($style['background'] ? 'background:'.$style['background'].';' : '')
            .($style['color'] ? 'color:'.$style['color'].';' : '')
            .'font-size:'.$style['font_size'].'px;width:'.$style['width'].'%;'
            .($style['border'] !== 'none'
                ? 'border:1px '.$style['border'].' '.$theme['primary'].';' : '')
            .'">'.$inner.'</section>';

        return match ($type) {
            'school_header' => $wrap($this->schoolHeader($props, $data, $theme)),
            'logo' => $wrap($this->logo($props, $data, $theme)),
            'motto' => $wrap('<em>'.$this->esc($data['school']['motto'] ?? '').'</em>'),
            'student_identity' => $wrap($this->identity($props, $data)),
            'photo' => $wrap($this->photo($props, $data)),
            'session_term' => $wrap($this->sessionTerm($props, $data)),
            'subject_results' => $wrap($this->subjectTable($props, $data, $theme)),
            'grading_legend' => $wrap($this->legend($data, $theme)),
            'attendance' => $wrap($this->attendance($data)),
            'behaviour' => $wrap($this->behaviour($props, $data, $theme)),
            'teacher_remarks' => $wrap($this->remark($props['label'] ?? 'Class Teacher Remark',
                $data['remarks']['teacher'] ?? $data['remarks']['general'] ?? null)),
            'principal_remarks' => $wrap($this->remark($props['label'] ?? 'Principal Remark',
                $data['remarks']['admin'] ?? null)),
            'signatures' => $wrap($this->signatures($props, $data)),
            'stamp' => $wrap($this->stamp($props, $data, $theme)),
            'promotion' => $wrap($this->promotion($data)),
            'custom_text' => $wrap($this->customText($props, $data)),
            'divider' => '<hr style="border:none;border-top:'.max(1, (int) ($props['thickness'] ?? 1))
                .'px solid '.$theme['accent'].';margin:6px 0">',
            'footer' => $wrap($this->footer($props, $data, $meta)),
            default => '',
        };
    }

    private function schoolHeader(array $props, array $data, array $theme): string
    {
        $school = $data['school'] ?? [];
        $html = '<div style="font-size:1.5em;font-weight:800;color:'.$theme['primary'].'">'
            .$this->esc($school['name'] ?? 'School').'</div>';
        if (! empty($school['header_subtitle'])) {
            $html .= '<div>'.$this->esc($school['header_subtitle']).'</div>';
        }
        $meta = [];
        if ($props['show_address'] ?? true) {
            $meta[] = $school['address'] ?? '';
        }
        if ($props['show_phone'] ?? true) {
            $meta[] = $school['phone'] ?? '';
        }
        $meta = array_filter($meta);
        if ($meta) {
            $html .= '<div style="opacity:.75">'.implode(' · ', array_map($this->esc(...), $meta)).'</div>';
        }
        $html .= '<div style="font-weight:700;margin-top:6px">'
            .$this->esc($props['title'] ?? 'Report Card').'</div>';

        return $html;
    }

    private function logo(array $props, array $data, array $theme): string
    {
        $size = max(24, min(200, (int) ($props['size'] ?? 64)));
        $path = $data['school']['logo_path'] ?? null;
        if ($path && preg_match('#^https?://#', (string) $path)) {
            return '<img src="'.$this->esc($path).'" alt="" style="width:'.$size
                .'px;height:'.$size.'px;object-fit:contain">';
        }
        $initial = mb_strtoupper(mb_substr((string) ($data['school']['name'] ?? 'S'), 0, 1));

        return '<span style="display:inline-block;width:'.$size.'px;height:'.$size
            .'px;line-height:'.$size.'px;border-radius:50%;background:'.$theme['primary']
            .';color:#fff;font-weight:800;font-size:'.round($size / 2).'px;text-align:center">'
            .$this->esc($initial).'</span>';
    }

    private function identity(array $props, array $data): string
    {
        $student = $data['student'] ?? [];
        $term = ucfirst($student['learner_term'] ?? 'learner');
        $rows = [[$term.' Name', $student['full_name'] ?? '']];
        if ($props['show_admission'] ?? true) {
            $rows[] = ['Admission No.', $student['admission_number'] ?? ''];
        }
        $class = trim(($student['class'] ?? '').' '.($student['stream'] ?? ''));
        $rows[] = ['Class', $class];
        if (! empty($student['arm'])) {
            $rows[] = ['Arm', $student['arm']];
        }
        if (! empty($student['inclination'])) {
            $rows[] = ['Inclination', $student['inclination']];
        }
        if (($props['show_gender'] ?? false) && ! empty($student['gender'])) {
            $rows[] = ['Gender', ucfirst((string) $student['gender'])];
        }
        if (($props['show_dob'] ?? false) && ! empty($student['date_of_birth'])) {
            $rows[] = ['Date of Birth', $student['date_of_birth']];
        }
        $html = '<table>';
        foreach ($rows as [$label, $value]) {
            $html .= '<tr><td style="width:35%;opacity:.7;padding:2px 6px">'.$this->esc($label)
                .'</td><td style="padding:2px 6px"><strong>'.$this->esc($value ?: '—')
                .'</strong></td></tr>';
        }

        return $html.'</table>';
    }

    private function photo(array $props, array $data): string
    {
        $size = max(40, min(180, (int) ($props['size'] ?? 84)));
        $radius = match ($props['shape'] ?? 'rounded') {
            'circle' => '50%', 'square' => '0', default => '10px',
        };
        $url = $data['student']['photo_url'] ?? null;
        if ($url) {
            return '<img src="'.$this->esc($url).'" alt="" style="width:'.$size.'px;height:'
                .$size.'px;object-fit:cover;border-radius:'.$radius.'">';
        }

        return '<span style="display:inline-block;width:'.$size.'px;height:'.$size
            .'px;border:1px dashed #94a3b8;border-radius:'.$radius
            .';color:#94a3b8;line-height:'.$size.'px;text-align:center">Photo</span>';
    }

    private function sessionTerm(array $props, array $data): string
    {
        $parts = array_filter([
            $data['academic_session'] ?? null,
            $data['term_name'] ?? ($data['session']['term'] ?? null),
            $data['session']['name'] ?? null,
        ]);
        $html = '<strong>'.implode(' · ', array_map($this->esc(...), $parts)).'</strong>';
        if (($props['show_next_term'] ?? true) && ! empty($data['next_term_resumption'])) {
            $html .= '<div>Next term resumes: '.$this->esc($data['next_term_resumption']).'</div>';
        }

        return $html;
    }

    private function subjectTable(array $props, array $data, array $theme): string
    {
        $columns = $props['columns'] ?? ['subject', 'total', 'grade'];
        $widths = $props['column_widths'] ?? [];
        $rowHeight = max(18, min(64, (int) ($props['row_height'] ?? 28)));
        $subjects = $data['results']['subjects'] ?? [];

        $head = '<tr>';
        foreach ($columns as $column) {
            $width = isset($widths[$column]) ? 'width:'.$widths[$column].'%;' : '';
            $head .= '<th style="'.$width.'background:'.$theme['primary']
                .';color:#fff;padding:8px;text-align:'.($column === 'subject' ? 'left' : 'center').'">'
                .$this->esc(ReportDesign::TABLE_COLUMNS[$column] ?? $column).'</th>';
        }
        $head .= '</tr>';

        $rows = '';
        foreach ($subjects as $row) {
            $rows .= '<tr style="min-height:'.$rowHeight.'px">';
            foreach ($columns as $column) {
                $align = in_array($column, ['subject', 'remark', 'teacher_remark'], true)
                    ? 'left' : 'center';
                $rows .= '<td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;text-align:'
                    .$align.'">'.$this->cell($column, $row, $props).'</td>';
            }
            $rows .= '</tr>';
        }
        if ($subjects === []) {
            $rows = '<tr><td colspan="'.count($columns)
                .'" style="padding:12px;text-align:center;opacity:.6">No subject results yet.</td></tr>';
        }

        $results = $data['results'] ?? [];
        $summary = '<div style="margin-top:8px;display:flex;gap:24px;flex-wrap:wrap">';
        $summary .= '<span>Total: <strong>'.$this->esc($results['total_score'] ?? '—').'</strong></span>';
        $summary .= '<span>Average: <strong>'.$this->esc($results['avg_score'] ?? '—').'%</strong></span>';
        if (! empty($results['mean_grade'])) {
            $summary .= '<span>Mean Grade: <strong>'.$this->esc($results['mean_grade']).'</strong></span>';
        }
        if (empty($data['is_nursery']) && ! empty($results['position'])) {
            $summary .= '<span>Position: <strong>'.$this->esc($results['position'])
                .(! empty($results['class_size']) ? ' / '.$this->esc($results['class_size']) : '')
                .'</strong></span>';
        }
        $summary .= '</div>';

        // Developmental summary (Nursery) rides with the results area.
        $dev = '';
        if (! empty($data['developmental']['areas'])) {
            foreach ($data['developmental']['areas'] as $area) {
                $dev .= '<div style="margin-top:8px"><strong>'.$this->esc($area['name'] ?? '').'</strong>';
                foreach ($area['milestones'] ?? [] as $m) {
                    $dev .= '<div>'.$this->esc($m['statement'] ?? '').' — <strong>'
                        .$this->esc(ucfirst((string) ($m['progress'] ?? ''))).'</strong></div>';
                }
                $dev .= '</div>';
            }
        }

        return '<table><thead>'.$head.'</thead><tbody>'.$rows.'</tbody></table>'.$summary.$dev;
    }

    private function cell(string $column, array $row, array $props): string
    {
        $state = $row['score_state'] ?? 'scored';
        $score = match ($state) {
            'absent' => 'ABS', 'exempt' => 'EXEMPT', 'not_applicable' => 'N/A',
            'missing' => '—',
            default => $row['raw_score'] ?? '—',
        };

        return match ($column) {
            'subject' => '<strong>'.$this->esc($row['subject_name'] ?? '—').'</strong>'
                .($props['show_components'] ?? true ? $this->componentsText($row) : ''),
            'code' => $this->esc($row['subject_code'] ?? '—'),
            'ca' => $this->esc($row['ca_score'] ?? '—'),
            'exam' => $this->esc($row['exam_score'] ?? '—'),
            'total' => $this->esc($score),
            'max' => $this->esc($row['max_mark'] ?? '—'),
            'percentage' => $row['percentage'] === null || ! isset($row['percentage'])
                ? '—' : $this->esc(round((float) $row['percentage'], 1)).'%',
            'grade' => '<strong>'.$this->esc($row['grade'] ?? '—').'</strong>',
            'points' => $this->esc($row['points'] ?? '—'),
            'remark' => $this->esc($row['remark'] ?? $row['remarks'] ?? ''),
            'teacher_remark' => $this->esc($row['teacher_remark'] ?? ''),
            default => '',
        };
    }

    private function componentsText(array $row): string
    {
        if (empty($row['components']) || ! is_array($row['components'])) {
            return '';
        }
        $parts = [];
        foreach ($row['components'] as $component) {
            $parts[] = $this->esc($component['name'] ?? '').': '
                .$this->esc($component['score'] ?? $component['rating'] ?? '—')
                .'/'.$this->esc($component['max_score'] ?? '—');
        }

        return '<div style="font-size:.85em;opacity:.65">'.implode(' · ', $parts).'</div>';
    }

    private function legend(array $data, array $theme): string
    {
        $legend = $data['grading_legend'] ?? [];
        if (! $legend) {
            return '';
        }
        $cells = '';
        foreach ($legend as $band) {
            $cells .= '<td style="padding:4px 8px;border:1px solid #e2e8f0;text-align:center"><strong>'
                .$this->esc($band['grade']).'</strong> '.$this->esc($band['range'])
                .($band['description'] ? '<div style="font-size:.85em;opacity:.7">'
                    .$this->esc($band['description']).'</div>' : '').'</td>';
        }

        return '<div style="font-weight:700;color:'.$theme['primary']
            .';margin-bottom:4px">Grading Legend</div><table><tr>'.$cells.'</tr></table>';
    }

    private function attendance(array $data): string
    {
        $att = $data['attendance'] ?? [];
        if (! $att) {
            return '';
        }

        return '<strong>Attendance:</strong> Present '.$this->esc($att['present'] ?? 0)
            .' · Absent '.$this->esc($att['absent'] ?? 0)
            .(isset($att['late']) ? ' · Late '.$this->esc($att['late']) : '')
            .' · Rate '.$this->esc($att['percentage'] ?? 0).'%';
    }

    private function behaviour(array $props, array $data, array $theme): string
    {
        $domains = $props['domains'] ?? ['behavioural', 'psychomotor'];
        $rows = collect($data['behaviour'] ?? [])
            ->filter(fn ($r) => in_array($r['domain'], $domains, true));
        // Legacy affective ratings fallback for older snapshots.
        if ($rows->isEmpty() && ! empty($data['affective_ratings'])) {
            $rows = collect($data['affective_ratings'])->map(fn ($rating, $trait) => [
                'domain' => 'behavioural',
                'category' => ucwords(str_replace('_', ' ', (string) $trait)),
                'rating_label' => $rating,
            ]);
        }
        if ($rows->isEmpty()) {
            return '';
        }
        $html = '';
        foreach ($rows->groupBy('domain') as $domain => $items) {
            $html .= '<div style="font-weight:700;color:'.$theme['primary'].';margin:6px 0 4px">'
                .($domain === 'psychomotor' ? 'Psychomotor' : 'Behavioural').'</div><table>';
            foreach ($items as $item) {
                $html .= '<tr><td style="padding:3px 8px;border-bottom:1px solid #e2e8f0">'
                    .$this->esc($item['category']).'</td><td style="padding:3px 8px;'
                    .'border-bottom:1px solid #e2e8f0;text-align:right"><strong>'
                    .$this->esc($item['rating_label'] ?? '—').'</strong></td></tr>';
            }
            $html .= '</table>';
        }

        return $html;
    }

    private function remark(string $label, ?string $body): string
    {
        return '<div style="font-weight:700">'.$this->esc($label).'</div><div>'
            .$this->esc($body ?: '—').'</div>';
    }

    private function signatures(array $props, array $data): string
    {
        $sig = $data['signatures'] ?? [];
        $cells = [];
        if ($props['show_teacher'] ?? true) {
            $cells[] = [$sig['teacher_name'] ?? '', $sig['teacher_title'] ?? 'Class Teacher'];
        }
        if ($props['show_principal'] ?? true) {
            $cells[] = [$sig['principal_name'] ?? '', $sig['principal_title'] ?? 'Principal'];
        }
        $html = '<table><tr>';
        foreach ($cells as [$name, $title]) {
            $html .= '<td style="padding:18px 12px 4px"><div style="border-top:1px solid #64748b;'
                .'padding-top:4px"><strong>'.$this->esc($name ?: '—').'</strong><div style="opacity:.7">'
                .$this->esc($title).'</div></div></td>';
        }

        return $html.'</tr></table>';
    }

    private function stamp(array $props, array $data, array $theme): string
    {
        $stamp = $data['stamp'] ?? [];
        $text = ($props['text'] ?? '') ?: ($stamp['text'] ?? '');
        if (empty($stamp['applied']) || $text === '') {
            return '';
        }

        return '<span style="display:inline-block;border:2px solid '.$theme['accent']
            .';color:'.$theme['accent'].';border-radius:8px;padding:8px 14px;'
            .'font-weight:800;transform:rotate(-4deg)">'.$this->esc($text).'</span>'
            .(! empty($stamp['stamped_at'])
                ? '<div style="font-size:.85em;opacity:.7">'.$this->esc($stamp['stamped_at']).'</div>' : '');
    }

    private function promotion(array $data): string
    {
        $html = '';
        $summary = $data['results']['summary'] ?? null;
        if (is_array($summary) && isset($summary['subjects_passed'])) {
            $html .= '<div>Subjects passed: <strong>'.$this->esc($summary['subjects_passed'])
                .'</strong> · Failed: <strong>'.$this->esc($summary['subjects_failed'] ?? 0).'</strong></div>';
        }
        if (! empty($data['promotion'])) {
            $html .= '<div><strong>Promotion:</strong> '.$this->esc($data['promotion']).'</div>';
        }

        return $html;
    }

    private function customText(array $props, array $data): string
    {
        $text = (string) ($props['text'] ?? '');
        if (! empty($props['binding'])) {
            $text = trim($text.' {{'.$props['binding'].'}}');
        }
        $text = $this->esc($text);
        $resolved = preg_replace_callback('/\{\{\s*([a-z0-9_.]+)\s*\}\}/i',
            function ($m) use ($data) {
                if (! in_array($m[1], ReportDesign::BINDINGS, true)) {
                    return '';
                }
                $value = $data;
                foreach (explode('.', $m[1]) as $part) {
                    // session.* bindings map onto the frozen snapshot shape.
                    if ($part === 'academic_session') {
                        $value = $data['academic_session'] ?? null;
                        break;
                    }
                    if ($part === 'term_name') {
                        $value = $data['term_name'] ?? null;
                        break;
                    }
                    $value = is_array($value) ? ($value[$part] ?? null) : null;
                }

                return $this->esc($value ?? '—');
            }, $text);

        return nl2br(strip_tags((string) $resolved, '<br>'));
    }

    private function footer(array $props, array $data, array $meta): string
    {
        $parts = [];
        if (! empty($data['footer_text'])) {
            $parts[] = $this->esc($data['footer_text']);
        }
        if (($props['show_generated'] ?? true) && ! empty($meta['generated_at'])) {
            $parts[] = 'Generated: '.$this->esc($meta['generated_at']);
        }
        if (($props['show_hash'] ?? true) && ! empty($meta['content_hash'])) {
            $parts[] = 'Verification: '.$this->esc(substr((string) $meta['content_hash'], 0, 16)).'…';
        }

        return '<div style="opacity:.6;font-size:.85em">'.implode(' · ', $parts).'</div>';
    }

    private function esc(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}
