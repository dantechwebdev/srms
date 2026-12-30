<?php

namespace App\Services\ReportCard;

use App\Models\ReportCard;

class ReportCardRendererService
{
    /**
     * Render the report card snapshot to a complete HTML string.
     * This is the single rendering path used for both PDF and web preview.
     * All data comes from the immutable snapshot — never from live DB queries.
     */
    public function toHtml(ReportCard $card): string
    {
        // Studio-generated cards render from their frozen design
        // snapshot; legacy cards keep the original layout. Either way
        // only the immutable data snapshot is read.
        if (! empty($card->design_snapshot) && is_array($card->snapshot)) {
            return app(\App\Services\ReportStudio\ReportStudioRenderer::class)
                ->render($card->design_snapshot, $card->snapshot, [
                    'generated_at' => $card->generated_at?->format('d M Y'),
                    'content_hash' => $card->content_hash,
                ]);
        }
        $snap    = $card->snapshot;
        $school  = $snap['school']  ?? [];
        $session = $snap['session'] ?? [];
        $student = $snap['student'] ?? [];
        $results = $snap['results'] ?? [];
        $att     = $snap['attendance'] ?? [];
        $developmental = $snap['developmental'] ?? null;
        $cardRemarks = $snap['remarks'] ?? [];
        $isNursery = (bool) ($snap['is_nursery'] ?? false);

        $subjects    = $results['subjects']    ?? [];
        $meanGrade   = $results['mean_grade']  ?? '—';
        $totalPoints = $results['total_points'] ?? 0;
        $avgScore    = $results['avg_score']    ?? 0;

        // Colored by is_pass rather than matching specific grade-label
        // strings: grade labels are entirely defined by whichever grading
        // scale is active (see GradingScale/GradeBand) — 'A1' under a
        // WAEC-style scale, 'Distinction' under a different one a school
        // might configure — so a hardcoded list of letter grades here
        // would silently stop working correctly the moment a school
        // switches scales, exactly as happened when this renderer still
        // matched against the old Kenyan A/A-/B+ labels after the grading
        // engine became configurable.
        $gradeColor = fn(?bool $isPass) => match(true) {
            $isPass === true  => '#16a34a',
            $isPass === false => '#dc2626',
            default           => '#64748b',
        };

        $esc = fn($value) => htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');

        $subjectRows = '';
        foreach ($subjects as $i => $row) {
            $bg    = $i % 2 === 0 ? '#f8fafc' : '#ffffff';
            $score = match ($row['score_state'] ?? ($row['is_absent'] ? 'absent' : 'scored')) {
                'absent' => 'ABS',
                'exempt' => 'EXEMPT',
                'not_applicable' => 'N/A',
                'missing' => '—',
                default => $esc($row['raw_score'] ?? '—'),
            };
            $grade = $esc($row['grade'] ?? '—');
            $color = array_key_exists('is_pass', $row) ? $gradeColor($row['is_pass']) : '#64748b';
            $subjectName = $esc($row['subject_name'] ?? '—');
            $maxMark     = $esc($row['max_mark'] ?? '—');
            $remark      = $esc($row['remark'] ?? $row['remarks'] ?? '');

            $ca = $esc($row['ca_score'] ?? '—');
            $exam = $esc($row['exam_score'] ?? '—');
            // Component breakdown (CA/test/assignment/practical/exam)
            // frozen in the snapshot, shown under the subject name.
            $componentText = '';
            if (! empty($row['components']) && is_array($row['components'])) {
                $parts = [];
                foreach ($row['components'] as $component) {
                    $parts[] = $esc($component['name'] ?? '')
                        . ': ' . $esc($component['score'] ?? $component['rating'] ?? '—')
                        . '/' . $esc($component['max_score'] ?? '—');
                }
                $componentText = "<div style='font-size:11px;color:#64748b'>"
                    . implode(' · ', $parts) . '</div>';
            }
            $subjectName .= $componentText;
            $subjectRows .= "
            <tr style='background:{$bg}'>
                <td style='padding:7px 12px;border-bottom:1px solid #e2e8f0'>{$subjectName}</td>
                <td style='padding:7px 12px;border-bottom:1px solid #e2e8f0;text-align:center'>{$ca}</td>
                <td style='padding:7px 12px;border-bottom:1px solid #e2e8f0;text-align:center'>{$exam}</td>
                <td style='padding:7px 12px;border-bottom:1px solid #e2e8f0;text-align:center;font-family:monospace'>{$score} / {$maxMark}</td>
                <td style='padding:7px 12px;border-bottom:1px solid #e2e8f0;text-align:center;font-weight:700;color:{$color}'>{$grade}</td>
                <td style='padding:7px 12px;border-bottom:1px solid #e2e8f0;color:#64748b;font-size:12px'>{$remark}</td>
            </tr>";
        }

        $attHtml = $att ? "
            <p style='margin:4px 0;font-size:13px'>Days Present: <strong>{$esc($att['present'] ?? 0)}</strong></p>
            <p style='margin:4px 0;font-size:13px'>Days Absent: <strong>{$esc($att['absent'] ?? 0)}</strong></p>
            <p style='margin:4px 0;font-size:13px'>Attendance Rate: <strong>{$esc($att['percentage'] ?? 0)}%</strong></p>
        " : '';

        $genDate     = $card->generated_at?->format('d M Y') ?? date('d M Y');
        $schoolName  = $esc($school['name'] ?? 'School');
        $schoolMotto = $esc($school['motto'] ?? '');
        $studentName = $esc($student['full_name'] ?? '');
        $admissionNo = $esc($student['admission_number'] ?? '');
        $studentClass = $esc($student['class'] ?? '');
        // From the immutable snapshot. Cards generated before
        // terminology was snapshotted have no term: neutral "Learner"
        // rather than guessing pupil/student from live records.
        $learnerTerm = in_array($student['learner_term'] ?? null, ['pupil', 'student', 'learner'], true)
            ? $student['learner_term'] : 'learner';
        $learnerLabel = ucfirst($learnerTerm);
        $studentStream = $esc($student['stream'] ?? '');
        $sessionName = $esc($session['name'] ?? '');
        $sessionTerm = $esc($session['term'] ?? '');
        $sessionYear = $esc($session['year'] ?? '');
        $examType    = $esc($session['exam_type'] ?? '');
        $meanGradeEsc = $esc($meanGrade);
        $totalPointsEsc = $esc($totalPoints);
        $avgScoreEsc = $esc($avgScore);
        $contentHash = $esc($card->content_hash);

        $devHtml = '';
        if ($developmental && ! empty($developmental['areas'])) {
            $devHtml = "<div style='padding:16px 24px;border-top:1px solid #e2e8f0'><h2 style='font-size:15px;margin:0 0 10px'>Developmental Progress</h2>";
            foreach ($developmental['areas'] as $area) {
                $devHtml .= "<h3 style='font-size:13px;margin:12px 0 4px'>" . $esc($area['name'] ?? '') . "</h3>";
                foreach ($area['milestones'] ?? [] as $m) {
                    $devHtml .= "<p style='margin:2px 0;font-size:13px'>" . $esc($m['statement'] ?? '')
                        . " — <strong>" . $esc(ucfirst((string) ($m['progress'] ?? ''))) . "</strong></p>";
                }
                foreach ($area['observations'] ?? [] as $o) {
                    $devHtml .= "<p style='margin:2px 0;font-size:13px;color:#475569'>" . $esc($o['summary'] ?? '') . "</p>";
                }
            }
            $devHtml .= "</div>";
        }
        $affectiveHtml = '';
        if (! empty($snap['affective_ratings']) && is_array($snap['affective_ratings'])) {
            $affectiveHtml = "<div style='padding:16px 24px;border-top:1px solid #e2e8f0'><h2 style='font-size:15px;margin:0 0 10px'>Affective Domain</h2>";
            foreach ($snap['affective_ratings'] as $trait => $rating) {
                $affectiveHtml .= "<p style='margin:2px 0;font-size:13px'>" . $esc(ucwords(str_replace('_', ' ', (string) $trait)))
                    . " — <strong>" . $esc($rating) . "</strong></p>";
            }
            $affectiveHtml .= "</div>";
        }
        $promotionHtml = '';
        $summary = $results['summary'] ?? null;
        if (is_array($summary) && isset($summary['subjects_passed'])) {
            $promotionHtml .= "<p style='margin:4px 0;font-size:13px'><strong>Summary:</strong> "
                . $esc($summary['subjects_passed']) . ' subject(s) passed, '
                . $esc($summary['subjects_failed'] ?? 0) . ' failed'
                . (! empty($summary['compulsory_total'])
                    ? '; compulsory passed ' . $esc($summary['compulsory_passed'] ?? 0)
                        . '/' . $esc($summary['compulsory_total']) : '')
                . '</p>';
        }
        if (! empty($snap['promotion'])) {
            $promotionHtml .= "<p style='margin:4px 0;font-size:13px'><strong>Promotion:</strong> " . $esc($snap['promotion']) . "</p>";
        }
        if (! empty($snap['next_term_resumption'])) {
            $promotionHtml .= "<p style='margin:4px 0;font-size:13px'><strong>Next Term Resumption:</strong> " . $esc($snap['next_term_resumption']) . "</p>";
        }
        if ($promotionHtml) {
            $promotionHtml = "<div style='padding:16px 24px;border-top:1px solid #e2e8f0'>{$promotionHtml}</div>";
        }
        $positionHtml = '';
        if (! $isNursery && ! empty($results['position'])) {
            $positionHtml = "<div class='summary-item'><div class='summary-value'>"
                . $esc($results['position']) . ($results['class_size'] ? ' / ' . $esc($results['class_size']) : '')
                . "</div><div class='summary-label'>Position</div></div>";
        }
        $totalScoreHtml = isset($results['total_score'])
            ? "<div class='summary-item'><div class='summary-value'>" . $esc($results['total_score'])
                . "</div><div class='summary-label'>Total Score</div></div>"
            : '';

        $remarksHtml = '';
        foreach (['teacher' => 'Class Teacher Remark', 'admin' => 'Head Teacher Remark', 'progression' => 'Progression'] as $key => $label) {
            if (! empty($cardRemarks[$key])) {
                $remarksHtml .= "<p style='margin:4px 0;font-size:13px'><strong>{$label}:</strong> " . $esc($cardRemarks[$key]) . "</p>";
            }
        }
        if ($remarksHtml) {
            $remarksHtml = "<div style='padding:16px 24px;border-top:1px solid #e2e8f0'>{$remarksHtml}</div>";
        }
        $photoHtml = ! empty($student['photo_url'])
            ? "<img src='" . $esc($student['photo_url']) . "' alt='' style='width:72px;height:72px;object-fit:cover;border-radius:8px;float:right'>"
            : '';
        $academicSession = $esc($snap['academic_session'] ?? '');
        $termName = $esc($snap['term_name'] ?? $session['term'] ?? '');

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Report Card — {$studentName}</title>
<style>
  body { font-family: 'Helvetica Neue', Arial, sans-serif; color: #0f172a; margin: 0; padding: 20px; background: #f8fafc; }
  .card { max-width: 780px; margin: 0 auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; overflow: hidden; }
  .header { background: #1d4ed8; color: #fff; padding: 24px 28px; }
  .header h1 { margin: 0 0 4px; font-size: 22px; letter-spacing: -0.5px; }
  .header p  { margin: 0; font-size: 13px; opacity: 0.85; }
  .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 0; border-bottom: 1px solid #e2e8f0; }
  .meta-section { padding: 16px 24px; }
  .meta-section:first-child { border-right: 1px solid #e2e8f0; }
  .meta-label { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: #64748b; margin-bottom: 8px; }
  .meta-row { display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 4px; }
  .meta-row span:first-child { color: #64748b; }
  table { width: 100%; border-collapse: collapse; }
  th { background: #f1f5f9; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px; color: #475569; padding: 10px 12px; text-align: left; }
  th.center { text-align: center; }
  .summary { background: #1d4ed8; color: #fff; padding: 16px 24px; display: flex; gap: 32px; align-items: center; }
  .summary-item { text-align: center; }
  .summary-value { font-size: 28px; font-weight: 800; line-height: 1; }
  .summary-label { font-size: 11px; opacity: 0.8; margin-top: 2px; }
  .footer { padding: 12px 24px; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; justify-content: space-between; font-size: 11px; color: #94a3b8; }
  @media print { body { padding: 0; background: #fff; } .card { border: none; border-radius: 0; } }
  @media (max-width: 640px) { body { padding: 8px; } .meta { grid-template-columns: 1fr; } .summary { flex-wrap: wrap; gap: 16px; } table { font-size: 12px; } th, td { padding: 6px !important; } }
</style>
</head>
<body>
<div class="card">
  <div class="header">
    <h1>{$schoolName}</h1>
    <p>{$schoolMotto}</p>
    <p style="margin-top:8px;font-size:14px;font-weight:600">Academic Report Card</p>
  </div>

  <div class="meta">
    <div class="meta-section">
      <div class="meta-label">{$learnerLabel} Information</div>
      {$photoHtml}
      <div class="meta-row"><span>Name</span><span><strong>{$studentName}</strong></span></div>
      <div class="meta-row"><span>Adm. No.</span><span>{$admissionNo}</span></div>
      <div class="meta-row"><span>Class</span><span>{$studentClass}</span></div>
      <div class="meta-row"><span>Stream</span><span>{$studentStream}</span></div>
    </div>
    <div class="meta-section">
      <div class="meta-label">Examination Details</div>
      <div class="meta-row"><span>Session</span><span><strong>{$academicSession}</strong></span></div>
      <div class="meta-row"><span>Assessment</span><span>{$sessionName}</span></div>
      <div class="meta-row"><span>Term</span><span>{$termName}</span></div>
      <div class="meta-row"><span>Year</span><span>{$sessionYear}</span></div>
      <div class="meta-row"><span>Type</span><span>{$examType}</span></div>
    </div>
  </div>

  <table>
    <thead>
      <tr>
        <th>Subject</th>
        <th class="center">CA</th>
        <th class="center">Exam</th>
        <th class="center">Total</th>
        <th class="center">Grade</th>
        <th>Remarks</th>
      </tr>
    </thead>
    <tbody>{$subjectRows}</tbody>
  </table>

  {$devHtml}
  {$affectiveHtml}
  {$remarksHtml}
  {$promotionHtml}
  <div class="summary">
    <div class="summary-item">
      <div class="summary-value">{$meanGradeEsc}</div>
      <div class="summary-label">Mean Grade</div>
    </div>
    <div class="summary-item">
      <div class="summary-value">{$totalPointsEsc}</div>
      <div class="summary-label">Total Points</div>
    </div>
    <div class="summary-item">
      <div class="summary-value">{$avgScoreEsc}%</div>
      <div class="summary-label">Average Score</div>
    </div>
    {$totalScoreHtml}
    {$positionHtml}
    <div style="flex:1;padding-left:24px;border-left:1px solid rgba(255,255,255,0.3)">
      {$attHtml}
    </div>
  </div>

  <div class="footer">
    <span>Generated: {$genDate}</span>
    <span>Hash: {$contentHash}</span>
  </div>
</div>
</body>
</html>
HTML;
    }
}
