<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamSession;
use App\Models\ReportCard;
use App\Models\ReportCardIssue;
use App\Models\ReportCardPreparation;
use App\Models\ReportStudioEvent;
use App\Models\ReportTemplate;
use App\Models\SchoolLevel;
use App\Models\Student;
use App\Models\StudentPhotoRequest;
use App\Services\ClassReportingService;
use App\Services\ReportStudio\ReportDataProvider;
use App\Services\ReportStudio\ReportDesign;
use App\Services\ReportStudio\ReportEntitlementService;
use App\Services\ReportStudio\ReportGenerationService;
use App\Services\ReportStudio\ReportStudioRenderer;
use App\Services\ReportStudio\ReportTemplateService;
use App\Services\ReportStudio\StudentReportHistoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Report Card Studio (Phases 6–9) for the module administrator:
 * gallery with real rendered previews, quick personalization,
 * structured editor, versioning, generation/publication exports,
 * corrections, photo approvals and the Reporting Management Centre.
 * All queries are module-scoped (LevelScoped + service guards).
 */
class ReportStudioController extends Controller
{
    public function __construct(
        private readonly ReportTemplateService $templates,
        private readonly ReportEntitlementService $entitlements,
        private readonly ReportDataProvider $data,
        private readonly ReportStudioRenderer $renderer,
        private readonly ReportGenerationService $generation,
        private readonly StudentReportHistoryService $history,
    ) {}

    private function level(Request $request): SchoolLevel
    {
        return SchoolLevel::findOrFail($request->user()->school_level_id);
    }

    /** Studio gallery + personalization + editor entry. */
    public function index(Request $request): InertiaResponse
    {
        $level = $this->level($request);
        $active = $this->templates->activeTemplate($level);

        return Inertia::render('Admin/ReportStudio/Index', [
            'module' => ['code' => $level->code, 'name' => $level->name],
            'gallery' => $this->templates->gallery($level),
            'categories' => \App\Services\ReportStudio\ReportTemplateCatalogue::categories(),
            'active_template_id' => $active->id,
            'capabilities' => $this->entitlements->capabilities(),
            'components' => collect(ReportDesign::COMPONENTS)
                ->map(fn ($c, $type) => ['type' => $type, 'label' => $c[0],
                    'mandatory' => $c[1], 'premium' => $c[2], 'defaults' => $c[3]])
                ->values(),
            'bindings' => ReportDesign::BINDINGS,
            'table_columns' => ReportDesign::TABLE_COLUMNS,
            'students' => Student::where('school_level_id', $level->id)
                ->where('status', 'active')->orderBy('first_name')->limit(200)
                ->get(['id', 'first_name', 'last_name', 'class_id', 'stream_id']),
            'exam_sessions' => ExamSession::with('class:id,name')
                ->whereHas('class', fn ($q) => $q->where('school_level_id', $level->id))
                ->orderByDesc('id')->limit(50)->get(['id', 'name', 'class_id']),
        ]);
    }

    /**
     * Real rendered preview (same renderer as PDF) for a gallery design,
     * a saved template, or an unsaved editor design. Modes: sample,
     * blank, actual (authorized learner in this module), print.
     */
    public function preview(Request $request): Response
    {
        $level = $this->level($request);
        $request->validate([
            'mode' => ['nullable', 'in:sample,blank,actual'],
            'template_id' => ['nullable', 'integer'],
            'system_key' => ['nullable', 'string'],
            'student_id' => ['nullable', 'integer'],
            'exam_session_id' => ['nullable', 'integer'],
        ]);
        $mode = $request->input('mode', 'sample');

        $design = null;
        $personalization = null;
        if ($request->filled('design')) {
            $design = ReportDesign::validate(
                is_array($request->input('design')) ? $request->input('design')
                    : json_decode((string) $request->input('design'), true) ?? [],
                premiumAllowed: true);
            $personalization = is_array($request->input('personalization'))
                ? $request->input('personalization') : null;
        } elseif ($request->filled('template_id')) {
            $template = ReportTemplate::findOrFail($request->integer('template_id'));
            $this->templates->assertOwnModule($request->user(), $template);
            $design = $template->design;
            $personalization = $template->personalization;
        } elseif ($request->filled('system_key')) {
            $entry = \App\Services\ReportStudio\ReportTemplateCatalogue::find(
                $request->input('system_key'));
            abort_unless($entry, 404);
            $design = $entry['design'];
        } else {
            $template = $this->templates->activeTemplate($level);
            $design = $template->design;
            $personalization = $template->personalization;
        }
        $design = ReportDesign::applyPersonalization($design, $personalization);

        if ($mode === 'actual') {
            $student = Student::where('school_level_id', $level->id)
                ->findOrFail($request->integer('student_id'));
            $session = ExamSession::whereHas('class',
                fn ($q) => $q->where('school_level_id', $level->id))
                ->findOrFail($request->integer('exam_session_id'));
            $data = $this->data->forStudent($student, $session, [
                'personalization' => $personalization ?? [], 'stamped' => true,
            ]);
        } elseif ($mode === 'blank') {
            $data = $this->data->blank($level->code);
        } else {
            $data = $this->data->sample($level->code);
        }

        $warnings = $this->data->warnings($data);
        $html = $this->renderer->render($design, $data, [
            'generated_at' => now()->format('d M Y'),
        ]);
        if ($warnings) {
            $banner = '<div style="background:#fef3c7;color:#92400e;padding:10px 14px;'
                .'font-family:sans-serif;font-size:13px"><strong>Preview warnings:</strong> '
                .htmlspecialchars(implode(' ', $warnings)).'</div>';
            $html = str_replace('<div class="rc">', $banner.'<div class="rc">', $html);
        }

        return response($html)->header('Content-Type', 'text/html');
    }

    public function personalize(Request $request, ReportTemplate $template): RedirectResponse
    {
        $this->templates->personalize($request->user(), $template, $request->all());

        return back()->with('success', 'Template personalized.');
    }

    public function saveDesign(Request $request, ReportTemplate $template): RedirectResponse
    {
        $request->validate(['design' => ['required', 'array']]);
        $this->templates->saveDesign($request->user(), $template, $request->input('design'));

        return back()->with('success', 'Design saved as a new version.');
    }

    public function activate(Request $request, ReportTemplate $template): RedirectResponse
    {
        $this->templates->activate($request->user(), $template);

        return back()->with('success', $template->name.' is now the active template.');
    }

    public function duplicate(Request $request, ReportTemplate $template): RedirectResponse
    {
        $request->validate(['name' => ['nullable', 'string', 'max:120']]);
        $copy = $this->templates->duplicate($request->user(), $template, $request->input('name'));

        return back()->with('success', 'Duplicated as '.$copy->name.'.');
    }

    public function restore(Request $request, ReportTemplate $template): RedirectResponse
    {
        $request->validate(['version' => ['nullable', 'integer']]);
        $this->templates->restore($request->user(), $template,
            $request->filled('version') ? $request->integer('version') : null);

        return back()->with('success', 'Template restored.');
    }

    public function archive(Request $request, ReportTemplate $template): RedirectResponse
    {
        $this->templates->archive($request->user(), $template);

        return back()->with('success', 'Template archived.');
    }

    public function versions(Request $request, ReportTemplate $template): Response
    {
        $this->templates->assertOwnModule($request->user(), $template);

        return response()->json($template->versions()->orderByDesc('version')
            ->get(['id', 'version', 'note', 'created_at']));
    }

    /** Admin Reporting Management Centre (integrates the Ops pipeline). */
    public function centre(Request $request): InertiaResponse
    {
        $level = $this->level($request);
        $active = $this->templates->activeTemplate($level);
        $status = $request->input('status');
        $search = trim((string) $request->input('search', ''));

        $preparations = ReportCardPreparation::query()
            ->with(['examSession:id,name', 'schoolClass:id,name,school_level_id',
                'stream:id,name', 'teacher:id,first_name,last_name'])
            ->whereHas('schoolClass', fn ($q) => $q->where('school_level_id', $level->id))
            ->when($status, fn ($q) => $q->where('pipeline_status', $status))
            ->when($search !== '', fn ($q) => $q->whereHas('schoolClass',
                fn ($c) => $c->where('name', 'like', "%{$search}%")))
            ->orderByDesc('id')->limit(100)->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'exam_session' => $p->examSession?->name,
                'exam_session_id' => $p->exam_session_id,
                'class_name' => $p->schoolClass?->name,
                'class_id' => $p->class_id,
                'stream_name' => $p->stream?->name,
                'stream_id' => $p->stream_id,
                'teacher' => $p->teacher
                    ? trim($p->teacher->first_name.' '.$p->teacher->last_name) : null,
                'pipeline_status' => $p->pipeline_status ?? 'draft',
                'return_reason' => $p->return_reason,
                'submitted_at' => $p->submitted_at?->toDateTimeString(),
                'published_at' => $p->published_at?->toDateTimeString(),
            ]);

        $counts = ReportCardPreparation::query()
            ->whereHas('schoolClass', fn ($q) => $q->where('school_level_id', $level->id))
            ->selectRaw('pipeline_status, COUNT(*) as total')
            ->groupBy('pipeline_status')->pluck('total', 'pipeline_status');

        $issues = ReportCardIssue::where('school_level_id', $level->id)
            ->orderByDesc('id')->limit(50)->get()
            ->map(fn ($i) => [
                'id' => $i->id, 'report_card_id' => $i->report_card_id,
                'status' => $i->status,
                'student' => $i->metadata['student']['name'] ?? null,
                'academic_session' => $i->metadata['academic_session'] ?? null,
                'term_name' => $i->metadata['term_name'] ?? null,
                'template_version' => $i->template_version,
                'correction_reason' => $i->correction_reason,
                'issued_at' => $i->issued_at?->toDateTimeString(),
            ]);

        $events = ReportStudioEvent::where('school_level_id', $level->id)
            ->orderByDesc('id')->limit(50)->get()
            ->map(fn ($e) => ['id' => $e->id, 'action' => $e->action,
                'subject_type' => $e->subject_type, 'subject_id' => $e->subject_id,
                'created_at' => $e->created_at?->toDateTimeString()]);

        $photoRequests = StudentPhotoRequest::with('student:id,first_name,last_name')
            ->where('school_level_id', $level->id)->where('status', 'pending')
            ->orderBy('id')->get()
            ->map(fn ($r) => ['id' => $r->id,
                'student' => $r->student
                    ? trim($r->student->first_name.' '.$r->student->last_name) : null,
                'created_at' => $r->created_at?->toDateTimeString()]);

        return Inertia::render('Admin/ReportStudio/Centre', [
            'module' => ['code' => $level->code, 'name' => $level->name],
            'active_template' => ['id' => $active->id, 'name' => $active->name,
                'version' => $active->version, 'tier' => $active->tier,
                'status' => $active->status],
            'capabilities' => $this->entitlements->capabilities(),
            'preparations' => $preparations,
            'counts' => [
                'incomplete' => (int) (($counts['draft'] ?? 0)
                    + ($counts['subject_in_progress'] ?? 0)
                    + ($counts['class_reporting_in_progress'] ?? 0)
                    + ($counts['returned_for_correction'] ?? 0)),
                'pending' => (int) (($counts['class_submitted'] ?? 0)
                    + ($counts['admin_review'] ?? 0)),
                'approved' => (int) (($counts['approved'] ?? 0) + ($counts['stamped'] ?? 0)),
                'published' => (int) (($counts['published'] ?? 0) + ($counts['archived'] ?? 0)),
            ],
            'filters' => ['status' => $status, 'search' => $search],
            'issues' => $issues,
            'events' => $events,
            'photo_requests' => $photoRequests,
            'photo_approval_required' => $this->history->photoApprovalRequired($level->id),
        ]);
    }

    /** Generate a whole class with the active template. */
    public function generateClass(Request $request): RedirectResponse
    {
        $level = $this->level($request);
        $request->validate([
            'exam_session_id' => ['required', 'integer'],
            'class_id' => ['required', 'integer'],
            'stream_id' => ['nullable', 'integer'],
            'confirm' => ['required', 'accepted'],
        ]);
        $session = ExamSession::whereHas('class',
            fn ($q) => $q->where('school_level_id', $level->id))
            ->findOrFail($request->integer('exam_session_id'));
        abort_unless((int) $session->class_id === $request->integer('class_id'), 422);
        $result = $this->generation->generateForClass($request->user(), $session,
            $request->integer('class_id'),
            $request->filled('stream_id') ? $request->integer('stream_id') : null);

        return back()->with('success',
            $result['cards']->count().' report card(s) generated'
            .($result['skipped'] ? ', '.count($result['skipped']).' skipped.' : '.'));
    }

    private function cardsForExport(Request $request): \Illuminate\Support\Collection
    {
        $level = $this->level($request);
        $request->validate([
            'exam_session_id' => ['required', 'integer'],
            'class_id' => ['required', 'integer'],
            'stream_id' => ['nullable', 'integer'],
        ]);
        $session = ExamSession::whereHas('class',
            fn ($q) => $q->where('school_level_id', $level->id))
            ->findOrFail($request->integer('exam_session_id'));
        // Ensure cards exist with the active template before export.
        $this->generation->generateForClass($request->user(), $session,
            $request->integer('class_id'),
            $request->filled('stream_id') ? $request->integer('stream_id') : null);

        return ReportCard::where('exam_session_id', $session->id)
            ->whereHas('student', fn ($q) => $q->where('class_id', $request->integer('class_id'))
                ->when($request->filled('stream_id'),
                    fn ($w) => $w->where('stream_id', $request->integer('stream_id'))))
            ->orderBy('student_id')->get();
    }

    public function zip(Request $request): BinaryFileResponse
    {
        $cards = $this->cardsForExport($request);
        abort_if($cards->isEmpty(), 422, 'No report cards to export.');
        $path = $this->generation->zipForCards($cards);
        ReportStudioEvent::record($this->level($request)->id, $request->user()->id,
            'report.zip_exported', 'exam_session', $request->integer('exam_session_id'),
            ['cards' => $cards->count()]);

        return response()->download($path, 'report-cards.zip')->deleteFileAfterSend();
    }

    public function combinedPdf(Request $request): Response
    {
        $cards = $this->cardsForExport($request);
        abort_if($cards->isEmpty(), 422, 'No report cards to export.');
        $bytes = $this->generation->combinedPdf($cards);
        ReportStudioEvent::record($this->level($request)->id, $request->user()->id,
            'report.combined_pdf_exported', 'exam_session',
            $request->integer('exam_session_id'), ['cards' => $cards->count()]);

        return response($bytes)
            ->header('Content-Type', str_starts_with($bytes, '%PDF')
                ? 'application/pdf' : 'text/html')
            ->header('Content-Disposition', 'attachment; filename="report-cards-combined.pdf"');
    }

    public function correct(Request $request, ReportCard $reportCard): RedirectResponse
    {
        $request->validate(['reason' => ['required', 'string', 'max:1000'],
            'confirm' => ['required', 'accepted']]);
        $this->generation->correct($request->user(), $reportCard, $request->input('reason'));

        return back()->with('success', 'Correction republished; previous issue superseded.');
    }

    public function decidePhoto(Request $request, StudentPhotoRequest $photoRequest): RedirectResponse
    {
        $request->validate(['approve' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500']]);
        $this->history->decidePhoto($request->user(), $photoRequest,
            $request->boolean('approve'), $request->input('note'));

        return back()->with('success', 'Photo request decided.');
    }
}
