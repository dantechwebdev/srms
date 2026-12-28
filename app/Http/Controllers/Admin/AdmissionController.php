<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AdmissionException;
use App\DTO\SubmitAdmissionDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admission\DecideAdmissionRequest;
use App\Http\Requests\Admission\SubmitAdmissionRequest;
use App\Models\AcademicSession;
use App\Models\Admission;
use App\Mail\AdmissionDecisionMail;
use App\Models\SchoolClass;
use App\Services\AdmissionService;
use App\Services\NotificationMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdmissionController extends Controller
{
    public function __construct(
        private readonly AdmissionService $admissions,
        private readonly NotificationMailer $mailer,
    ) {}

    public function index(Request $request): Response
    {
        $query = Admission::with(['intendedClass', 'academicSession', 'student'])->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', $request->get('status'));
        }

        return Inertia::render('Admissions/Index', [
            'admissions' => $query->paginate(25)->withQueryString(),
            'filters'    => $request->only(['status']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admissions/Create', [
            'classes'  => SchoolClass::orderBy('name')->get(['id', 'name']),
            'sessions' => AcademicSession::orderByDesc('id')->get(['id', 'name']),
        ]);
    }

    public function store(SubmitAdmissionRequest $request): RedirectResponse
    {
        $admission = $this->admissions->submit(SubmitAdmissionDTO::fromRequest($request->validated()));

        return redirect()->route('admin.admissions.show', $admission)
            ->with('success', "Application {$admission->reference_number} submitted.");
    }

    public function show(Admission $admission): Response
    {
        return Inertia::render('Admissions/Show', [
            'admission' => $admission->load(['intendedClass', 'academicSession', 'reviewedBy', 'student']),
        ]);
    }

    public function startReview(Admission $admission, Request $request): RedirectResponse
    {
        try {
            $this->admissions->startReview($admission, $request->user()->id);
            return back()->with('success', 'Application marked as under review.');
        } catch (AdmissionException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function decide(DecideAdmissionRequest $request, Admission $admission): RedirectResponse
    {
        try {
            if ($request->validated('decision') === 'approve') {
                $student = $this->admissions->approve($admission, $request->user()->id, $request->validated('notes'));
                $note    = $this->notifyDecision($admission, 'admitted', $student->admission_number);

                return redirect()->route('admin.students.show', $student)
                    ->with('success', "{$student->full_name} admitted as {$student->admission_number}. {$note}");
            }

            $this->admissions->reject($admission, $request->user()->id, $request->validated('notes'));
            $note = $this->notifyDecision($admission, 'rejected');

            return back()->with('success', "Application rejected. {$note}");
        } catch (AdmissionException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    /**
     * Email the decision to the guardian after it has been recorded.
     * Failure-isolated: a mail problem never undoes or blocks the
     * decision; the flash note reports sent / skipped / failed.
     */
    private function notifyDecision(Admission $admission, string $decision, ?string $admissionNumber = null): string
    {
        try {
            $admission->refresh();

            $result = $this->mailer->send(
                $admission->guardian_email,
                new AdmissionDecisionMail($admission, $decision, $this->mailer->branding(), $admissionNumber),
                'admissions',
            );
        } catch (\Throwable) {
            $result = 'failed';
        }

        return match ($result) {
            'sent'    => 'Decision email sent to the guardian.',
            'failed'  => 'Decision email could not be sent; please contact the guardian another way.',
            default   => 'No decision email sent (no guardian email on file, or admission notifications are off).',
        };
    }

    public function withdraw(Admission $admission): RedirectResponse
    {
        try {
            $this->admissions->withdraw($admission);
            return back()->with('success', 'Application withdrawn.');
        } catch (AdmissionException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }
}
