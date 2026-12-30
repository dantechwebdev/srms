<?php

namespace App\Services;

use App\Enums\ReportCardState;
use App\Models\AcademicSession;
use App\Models\Admission;
use App\Models\Attendance;
use App\Models\ExamSession;
use App\Models\Invoice;
use App\Models\ReportCard;
use App\Models\Result;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Support\LevelModule;
use Illuminate\Support\Facades\DB;

/**
 * Term lifecycle, derived from real data — there is deliberately no stored
 * "phase" column that could disagree with reality.
 *
 * Derivation (first match wins):
 *  1. setup          — no current term, or no active classes, or no active
 *                      students: the school cannot run a term yet.
 *  2. rollover_ready — current term's end_date has passed AND report cards
 *                      for the term are published (or no exam sessions were
 *                      ever created): time to promote / roll over.
 *  3. published      — at least one report card for a current-term exam
 *                      session is in the Published state.
 *  4. review         — results are essentially complete (>= 90% of expected
 *                      student×subject entries across current-term exam
 *                      sessions) but nothing is published yet.
 *  5. results_entry  — at least one result exists for a current-term exam
 *                      session, but entry is still incomplete.
 *  6. in_session     — term is running; attendance/teaching phase.
 *
 * "Current-term exam sessions" are those linked by term_id to the current
 * Term. Legacy sessions created before term_id existed are not counted;
 * new sessions should be linked (see ExamSession model note).
 *
 * This service only *reports* and *links* — it never advances, publishes or
 * promotes anything. Those stay explicit admin actions on their own pages.
 */
class TermLifecycleService
{
    public const PHASES = [
        'setup'          => 'Setup',
        'in_session'     => 'In session',
        'results_entry'  => 'Results entry',
        'review'         => 'Review',
        'published'      => 'Published',
        'rollover_ready' => 'Rollover ready',
    ];

    private const REVIEW_THRESHOLD = 0.90;

    public function summary(): array
    {
        $session = AcademicSession::current()->first();
        $term    = Term::current()->first();

        $classesTotal   = SchoolClass::active()->count();
        $studentsActive = Student::active()->count();

        $signals = $this->signals($term, $classesTotal);

        $phase = $this->derivePhase($term, $classesTotal, $studentsActive, $signals);

        return [
            'session'     => $session ? ['id' => $session->id, 'name' => $session->name] : null,
            'term'        => $term ? [
                'id'         => $term->id,
                'name'       => $term->name,
                'start_date' => $term->start_date?->toDateString(),
                'end_date'   => $term->end_date?->toDateString(),
            ] : null,
            'phase'       => $phase,
            'phase_label' => self::PHASES[$phase],
            'phases'      => collect(self::PHASES)
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label])
                ->values()
                ->all(),
            'signals'     => $signals,
            'next_action' => $this->nextAction($phase, $signals),
        ];
    }

    private function derivePhase(?Term $term, int $classesTotal, int $studentsActive, array $signals): string
    {
        if ($term === null || $classesTotal === 0 || $studentsActive === 0) {
            return 'setup';
        }

        $termEnded = $term->end_date !== null && $term->end_date->isPast();

        if ($termEnded && ($signals['report_cards_published'] > 0 || $signals['exam_sessions'] === 0)) {
            return 'rollover_ready';
        }

        if ($signals['report_cards_published'] > 0) {
            return 'published';
        }

        if ($signals['results_expected'] > 0
            && $signals['results_entered'] / $signals['results_expected'] >= self::REVIEW_THRESHOLD) {
            return 'review';
        }

        if ($signals['results_entered'] > 0) {
            return 'results_entry';
        }

        return 'in_session';
    }

    private function signals(?Term $term, int $classesTotal): array
    {
        $today = today()->toDateString();

        $markedTodayIds = Attendance::whereDate('date', $today)
            ->distinct()
            ->pluck('class_id')
            ->all();

        $unmarked = SchoolClass::active()
            ->when($markedTodayIds !== [], fn ($q) => $q->whereNotIn('id', $markedTodayIds))
            ->orderBy('name')
            ->pluck('name');

        $examSessions = $term
            ? ExamSession::where('term_id', $term->id)->get(['id', 'class_id', 'is_published'])
            : collect();

        // Expected results = active students in the session's class ×
        // subjects assigned to that class. Sessions whose class has no
        // assigned subjects contribute no expectation (we cannot know what
        // "complete" means for them) but their entered results still count.
        $expected = 0;
        $missingByClass = [];
        foreach ($examSessions as $examSession) {
            $roster = app(SubjectRosterService::class);
            if ($roster->isSecondaryClass((int) $examSession->class_id)) {
                // Class-derived: each placement's students x its
                // curriculum subjects; entered counts only applicable
                // subject results for those students.
                $want = 0;
                $entered = 0;
                $byPlacement = Student::active()
                    ->where('class_id', $examSession->class_id)
                    ->get(['id', 'stream_id'])
                    ->groupBy(fn ($st) => $st->stream_id ?? 0);
                foreach ($byPlacement as $sid => $group) {
                    $applicable = $roster->applicableSubjectIds(
                        (int) $examSession->class_id, $sid === 0 ? null : (int) $sid);
                    $want += $group->count() * count($applicable);
                    $entered += Result::where('exam_session_id', $examSession->id)
                        ->whereIn('student_id', $group->pluck('id')->all() ?: [0])
                        ->when($applicable !== [], fn ($q) => $q->whereIn('subject_id', $applicable))
                        ->count();
                }
            } else {
                $students = Student::active()->where('class_id', $examSession->class_id)->count();
                $subjects = DB::table('class_subjects')->where('class_id', $examSession->class_id)->count();
                $entered  = Result::where('exam_session_id', $examSession->id)->count();
                $want     = $students * $subjects;
            }
            $expected += $want;
            if ($want > $entered) {
                $missingByClass[] = [
                    'class'   => SchoolClass::find($examSession->class_id)?->name ?? 'Unknown class',
                    'missing' => $want - $entered,
                    'href'    => "/admin/results/sessions/{$examSession->id}/entry",
                ];
            }
        }

        $entered = $examSessions->isEmpty()
            ? 0
            : Result::whereIn('exam_session_id', $examSessions->pluck('id'))->count();

        $publishedCards = $examSessions->isEmpty()
            ? 0
            : ReportCard::whereIn('exam_session_id', $examSessions->pluck('id'))
                ->where('state', ReportCardState::Published)
                ->count();

        return [
            'classes_total'              => $classesTotal,
            'classes_unmarked_today'     => $unmarked->count(),
            'classes_unmarked_names'     => $unmarked->take(5)->values()->all(),
            'exam_sessions'              => $examSessions->count(),
            'results_entered'            => $entered,
            'results_expected'           => $expected,
            'results_missing_by_class'   => array_slice($missingByClass, 0, 5),
            'report_cards_published'     => $publishedCards,
            'unpaid_invoices'            => $term
                ? Invoice::where('term_id', $term->id)->outstanding()->count()
                : 0,
            'pending_admissions'         => Admission::pending()->count(),
        ];
    }

    private function nextAction(string $phase, array $signals): array
    {
        return match ($phase) {
            'setup' => [
                'label' => 'Finish school setup',
                'href'  => '/admin/setup',
                'hint'  => 'Complete the setup checklist so the term can run.',
            ],
            'in_session' => $signals['classes_unmarked_today'] > 0
                ? [
                    'label' => 'Take today\'s attendance',
                    'href'  => '/admin/attendance',
                    'hint'  => "{$signals['classes_unmarked_today']} class(es) have not marked attendance today.",
                ]
                : [
                    'label' => 'Create an exam session',
                    'href'  => '/admin/results/sessions/create',
                    'hint'  => 'Attendance is up to date. When assessments start, create an exam session to enter results against.',
                ],
            'results_entry' => [
                'label' => 'Continue results entry',
                'href'  => $signals['results_missing_by_class'][0]['href'] ?? '/admin/results',
                'hint'  => 'Some classes still have missing results for this term.',
            ],
            'review' => [
                'label' => 'Review & generate report cards',
                'href'  => '/admin/report-cards',
                'hint'  => 'Results look complete. Generate, lock and publish report cards when ready.',
            ],
            'published' => [
                'label' => 'Manage report cards & PINs',
                'href'  => '/admin/report-cards',
                'hint'  => 'Report cards are published for this term. Issue PINs so parents/'.LevelModule::currentLearnerTerm(plural: true).' can access them.',
            ],
            'rollover_ready' => [
                'label' => 'Promote '.LevelModule::currentLearnerTerm(plural: true),
                'href'  => '/admin/promotions',
                'hint'  => 'This term has ended. Run promotions, then set the next term as current in the calendar.',
            ],
        };
    }
}
