<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AdmissionException;
use App\DTO\SubmitAdmissionDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admission\DecideAdmissionRequest;
use App\Http\Requests\Admission\SubmitAdmissionRequest;
use App\Models\AcademicSession;
use App\Models\Admission;
use App\Models\SchoolClass;
use App\Services\AdmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdmissionController extends Controller
{
    public function __construct(private readonly AdmissionService $admissions) {}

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

                return redirect()->route('admin.students.show', $student)
                    ->with('success', "{$student->full_name} admitted as {$student->admission_number}.");
            }

            $this->admissions->reject($admission, $request->user()->id, $request->validated('notes'));

            return back()->with('success', 'Application rejected.');
        } catch (AdmissionException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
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
