<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\FeeException;
use App\DTO\IssueInvoiceDTO;
use App\DTO\RecordPaymentDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Fee\ApplyWaiverRequest;
use App\Http\Requests\Fee\FeeCategoryRequest;
use App\Http\Requests\Fee\FeeStructureRequest;
use App\Http\Requests\Fee\IssueClassInvoicesRequest;
use App\Http\Requests\Fee\IssueInvoiceRequest;
use App\Http\Requests\Fee\RecordExpenseRequest;
use App\Http\Requests\Fee\RecordPaymentRequest;
use App\Http\Requests\Fee\VoidPaymentRequest;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FeeCategory;
use App\Models\FeeStructure;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Services\FeeReminderService;
use App\Services\FeeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FeeController extends Controller
{
    public function __construct(private readonly FeeService $fees) {}

    public function categoriesIndex(): Response
    {
        return Inertia::render('Fees/Categories', ['categories' => FeeCategory::orderBy('name')->get()]);
    }

    public function storeCategory(FeeCategoryRequest $request): RedirectResponse
    {
        FeeCategory::create($request->validated());

        return back()->with('success', 'Fee category created.');
    }

    public function updateCategory(FeeCategoryRequest $request, FeeCategory $category): RedirectResponse
    {
        $category->update($request->validated());

        return back()->with('success', 'Fee category updated.');
    }

    public function structuresIndex(Request $request): Response
    {
        return Inertia::render('Fees/Structures', [
            'structures' => FeeStructure::with(['category', 'class', 'term'])->orderByDesc('id')->get(),
            'categories' => FeeCategory::active()->orderBy('name')->get(['id', 'name']),
            'classes'    => SchoolClass::orderBy('name')->get(['id', 'name']),
            'terms'      => Term::with('academicSession')->orderByDesc('id')->get(),
        ]);
    }

    public function storeStructure(FeeStructureRequest $request): RedirectResponse
    {
        FeeStructure::create($request->validated());

        return back()->with('success', 'Fee structure saved.');
    }

    public function invoicesIndex(Request $request): Response
    {
        $invoices = Invoice::with(['student', 'term'])
            ->when($request->filled('term_id'), fn ($q) => $q->where('term_id', $request->integer('term_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->get('status')))
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Fees/Invoices', [
            'invoices' => $invoices,
            'terms'    => Term::with('academicSession')->orderByDesc('id')->get(),
            'classes'  => SchoolClass::orderBy('name')->get(['id', 'name']),
            'filters'  => $request->only(['term_id', 'status']),
            // For the bulk-reminder confirm dialog (same term filter).
            'outstandingCount' => Invoice::outstanding()
                ->when($request->filled('term_id'), fn ($q) => $q->where('term_id', $request->integer('term_id')))
                ->count(),
        ]);
    }

    public function showInvoice(Invoice $invoice): Response
    {
        return Inertia::render('Fees/InvoiceShow', [
            'invoice' => $invoice->load(['student', 'term.academicSession', 'items.category', 'payments.recordedBy', 'waivers.approvedBy']),
        ]);
    }

    public function issueInvoice(IssueInvoiceRequest $request): RedirectResponse
    {
        try {
            $invoice = $this->fees->issueInvoice(IssueInvoiceDTO::fromRequest($request->validated(), $request->user()->id));

            return redirect()->route('admin.fees.invoices.show', $invoice)->with('success', 'Invoice issued.');
        } catch (FeeException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function issueClassInvoices(IssueClassInvoicesRequest $request): RedirectResponse
    {
        $invoices = $this->fees->issueInvoicesForClass(
            $request->integer('class_id'),
            $request->integer('term_id'),
            $request->user()->id,
        );

        return back()->with('success', "{$invoices->count()} invoice(s) issued or already existed for this class/term.");
    }

    /** Email a fee reminder for one invoice to the guardian contact. */
    public function remindInvoice(Invoice $invoice, FeeReminderService $reminders): RedirectResponse
    {
        return match ($reminders->sendForInvoice($invoice)) {
            'sent'    => back()->with('success', "Fee reminder sent for invoice {$invoice->invoice_number}."),
            'failed'  => back()->with('error', "Fee reminder for invoice {$invoice->invoice_number} failed to send — check the mail settings."),
            default   => back()->with('warning', "No reminder sent for invoice {$invoice->invoice_number} — it is settled, fee reminders are off, or there is no contact email."),
        };
    }

    /**
     * Email reminders for all outstanding invoices, optionally filtered
     * by term and/or class. Capped per run (FeeReminderService::MAX_BULK).
     */
    public function remindBulk(Request $request, FeeReminderService $reminders): RedirectResponse
    {
        $data = $request->validate([
            'term_id'  => ['nullable', 'integer', \App\Support\LevelModule::existsInModule('terms')],
            'class_id' => ['nullable', 'integer', \App\Support\LevelModule::existsInModule('school_classes')],
        ]);

        $invoices = Invoice::outstanding()
            ->with(['student.guardians', 'student.user', 'term.academicSession'])
            ->when($data['term_id'] ?? null, fn ($q, $termId) => $q->where('term_id', $termId))
            ->when($data['class_id'] ?? null, fn ($q, $classId) => $q->whereHas(
                'student', fn ($s) => $s->where('class_id', $classId)
            ))
            ->orderBy('id')
            ->limit(FeeReminderService::MAX_BULK + 1)
            ->get();

        $counts = $reminders->sendBulk($invoices);

        return back()->with(
            FeeReminderService::summaryFlashKey($counts),
            FeeReminderService::summaryMessage($counts),
        );
    }

    public function recordPayment(RecordPaymentRequest $request): RedirectResponse
    {
        try {
            $this->fees->recordPayment(RecordPaymentDTO::fromRequest($request->validated(), $request->user()->id));

            return back()->with('success', 'Payment recorded.');
        } catch (FeeException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function voidPayment(VoidPaymentRequest $request, Payment $payment): RedirectResponse
    {
        try {
            $this->fees->voidPayment($payment, $request->validated('reason'));

            return back()->with('success', 'Payment voided.');
        } catch (FeeException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function applyWaiver(ApplyWaiverRequest $request, Invoice $invoice): RedirectResponse
    {
        try {
            $this->fees->applyWaiver(
                $invoice,
                (float) $request->validated('amount'),
                $request->validated('reason_type'),
                $request->validated('reason'),
                $request->user()->id,
            );

            return back()->with('success', 'Waiver applied.');
        } catch (FeeException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }

    public function studentLedger(Student $student): Response
    {
        return Inertia::render('Fees/StudentLedger', [
            'student'  => $student,
            'invoices' => Invoice::forStudent($student->id)->with(['term.academicSession', 'items', 'payments'])->orderByDesc('id')->get(),
        ]);
    }

    public function summary(Request $request): Response
    {
        $term = $request->filled('term_id')
            ? Term::findOrFail($request->integer('term_id'))
            : Term::current()->first();

        return Inertia::render('Fees/Summary', [
            'term'    => $term?->load('academicSession'),
            'summary' => $term ? $this->fees->termFinancialSummary($term->id) : null,
            'terms'   => Term::with('academicSession')->orderByDesc('id')->get(),
        ]);
    }

    // ── Expenses ─────────────────────────────────────────────────────────

    public function expensesIndex(Request $request): Response
    {
        return Inertia::render('Fees/Expenses', [
            'expenses'   => Expense::with(['category', 'term', 'recordedBy'])
                ->orderByDesc('id')->paginate(25)->withQueryString(),
            'categories' => ExpenseCategory::where('is_active', true)->orderBy('name')->get(),
            'terms'      => Term::with('academicSession')->orderByDesc('id')->get(),
        ]);
    }

    public function storeExpense(RecordExpenseRequest $request): RedirectResponse
    {
        $this->fees->recordExpense($request->validated(), $request->user()->id);

        return back()->with('success', 'Expense recorded and awaiting approval.');
    }

    public function decideExpense(Request $request, Expense $expense): RedirectResponse
    {
        $request->validate(['approve' => ['required', 'boolean']]);

        try {
            $this->fees->decideExpense($expense, $request->boolean('approve'), $request->user()->id);

            return back()->with('success', $request->boolean('approve') ? 'Expense approved.' : 'Expense rejected.');
        } catch (FeeException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
    }
}
