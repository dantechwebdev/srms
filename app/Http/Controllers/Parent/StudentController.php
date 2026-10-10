<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\Invoice;
use App\Models\ReportCard;
use App\Models\Student;
use App\Services\GuardianAccessService;
use App\Services\ReportCard\ReportCardPdfService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A parent's view of one of their own children. Every action here starts
 * by checking GuardianAccessService::canAccessStudent() — the student
 * route-model binding alone proves the ID is real, never that it belongs
 * to this parent.
 */
class StudentController extends Controller
{
    public function __construct(
        private readonly GuardianAccessService $access,
        private readonly ReportCardPdfService  $pdf,
    ) {}

    public function show(Request $request, Student $student): Response
    {
        abort_unless($this->access->canAccessStudent($request->user(), $student->id), 403);

        $reportCards = ReportCard::with('examSession')
            ->forStudent($student->id)
            ->published()
            ->orderByDesc('published_at')
            ->get()
            ->map(fn (ReportCard $card) => [
                'id'           => $card->id,
                'exam_session' => $card->examSession?->name,
                'state'        => $card->state,
                'published_at' => $card->published_at?->toIso8601String(),
                'mean_grade'   => $card->snapshot['results']['mean_grade'] ?? null,
                'download_url' => $this->freshSignedUrl($card),
            ]);

        $from = now()->subDays(90)->toDateString();
        $attendanceRecords = Attendance::forStudent($student->id)->dateRange($from, today()->toDateString())->get();
        $total   = $attendanceRecords->count();
        $present = $attendanceRecords->filter(fn ($r) => $r->status->countsAsPresent())->count();

        $invoices = Invoice::forStudent($student->id)->with('term.academicSession')->orderByDesc('id')->get();

        return Inertia::render('Parent/StudentShow', [
            'student'      => $student->load(['class', 'stream']),
            'report_cards' => $reportCards,
            'attendance'   => [
                'total' => $total, 'present' => $present,
                'percentage' => $total > 0 ? round(($present / $total) * 100, 1) : null,
            ],
            'invoices' => $invoices,
        ]);
    }

    /**
     * Reuses a still-valid stored signed URL rather than writing a fresh
     * one (and its expiry) on every single page view — this is a read
     * action; ReportCardPdfService::signedUrl() is only called when the
     * stored URL is missing or has actually expired.
     */
    private function freshSignedUrl(ReportCard $card): string
    {
        if ($card->signed_url && $card->signed_url_expires_at?->isFuture()) {
            return $card->signed_url;
        }

        return $this->pdf->signedUrl($card);
    }
}
