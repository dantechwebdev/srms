<?php

namespace App\Services;

use App\DTO\IssueInvoiceDTO;
use App\DTO\RecordPaymentDTO;
use App\Exceptions\FeeException;
use App\Models\Expense;
use App\Models\FeeStructure;
use App\Models\FeeWaiver;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Term;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fees, payments, waivers, and basic expense tracking.
 *
 * Money handling follows the same discipline the report-card engine
 * already established for results: every state change is one atomic
 * transaction, financial records are never silently edited after the fact
 * (a wrong payment is voided with a reason, not overwritten), and a
 * denormalized running total (invoices.amount_paid/amount_waived) is kept
 * in sync from the transaction that changes it rather than recomputed by
 * summing on every read — cheap to query, correct because every write
 * path that could change it goes through this one service.
 */
class FeeService
{
    /**
     * Generate an invoice for one student for one term from that class's
     * configured fee structures. A structure edited later never rewrites
     * an invoice already issued from it — invoice_items are copied in at
     * generation time, not referenced live.
     *
     * @throws FeeException
     */
    public function issueInvoice(IssueInvoiceDTO $dto): Invoice
    {
        $student = Student::findOrFail($dto->studentId);
        $term    = Term::with('academicSession')->findOrFail($dto->termId);

        if (Invoice::where('student_id', $student->id)->where('term_id', $term->id)->exists()) {
            throw FeeException::invoiceAlreadyExists($student->full_name, $term->name);
        }

        $structures = FeeStructure::where('class_id', $student->class_id)
            ->where('term_id', $term->id)
            ->with('category')
            ->get();

        if ($structures->isEmpty()) {
            throw FeeException::noFeeStructureForClass($student->class?->name ?? 'this class', $term->name);
        }

        return DB::transaction(function () use ($student, $term, $structures, $dto): Invoice {
            $invoice = Invoice::create([
                'invoice_number' => $this->generateInvoiceNumber(),
                'student_id'     => $student->id,
                'term_id'        => $term->id,
                'total_amount'   => $structures->sum('amount'),
                'due_date'       => $dto->dueDate,
                'generated_by'   => $dto->generatedBy,
                'status'         => 'unpaid',
            ]);

            foreach ($structures as $structure) {
                InvoiceItem::create([
                    'invoice_id'      => $invoice->id,
                    'fee_category_id' => $structure->fee_category_id,
                    'description'     => $structure->category->name,
                    'amount'          => $structure->amount,
                ]);
            }

            return $invoice->fresh('items');
        });
    }

    /**
     * Generate invoices for every active student in a class for a term,
     * skipping students who already have one — the same idempotent
     * "skip what already exists" pattern PinService uses for bulk PIN
     * generation, so re-running this after adding a late enrollee is safe.
     *
     * @return Collection<int, Invoice>
     */
    public function issueInvoicesForClass(int $classId, int $termId, int $generatedBy): Collection
    {
        return Student::where('class_id', $classId)->active()->get()
            ->map(function (Student $student) use ($termId, $generatedBy) {
                try {
                    return $this->issueInvoice(new IssueInvoiceDTO($student->id, $termId, $generatedBy, null));
                } catch (FeeException) {
                    return Invoice::where('student_id', $student->id)->where('term_id', $termId)->first();
                }
            })
            ->filter();
    }

    /**
     * Record a payment against an invoice and update its running totals
     * and status in one transaction.
     *
     * @throws FeeException
     */
    public function recordPayment(RecordPaymentDTO $dto): Payment
    {
        return DB::transaction(function () use ($dto): Payment {
            $invoice = Invoice::lockForUpdate()->findOrFail($dto->invoiceId);
            $balance = (float) $invoice->balance;

            if ($dto->amount > $balance + 0.001) { // small epsilon for float comparison
                throw FeeException::paymentExceedsBalance(
                    number_format($dto->amount, 2),
                    number_format($balance, 2),
                );
            }

            $payment = Payment::create([
                'payment_reference' => $this->generatePaymentReference(),
                'invoice_id'         => $invoice->id,
                'amount'             => $dto->amount,
                'channel'            => $dto->channel,
                'gateway_reference'  => $dto->gatewayReference,
                'paid_on'            => $dto->paidOn,
                'recorded_by'        => $dto->recordedBy,
                'notes'              => $dto->notes,
            ]);

            $this->recalculateInvoiceStatus($invoice->fresh());

            return $payment;
        });
    }

    /**
     * Void a mistaken payment. The payment row is soft-deleted (never hard
     * deleted, and never edited in place) so the record of the mistake and
     * its correction both remain in history; the invoice's running totals
     * are recalculated to exclude it.
     *
     * @throws FeeException
     */
    public function voidPayment(Payment $payment, string $reason): void
    {
        if (trim($reason) === '') {
            throw FeeException::cannotVoidWithoutReason();
        }

        DB::transaction(function () use ($payment, $reason): void {
            $payment->update(['notes' => trim($payment->notes . "\n[VOIDED: {$reason}]")]);
            $payment->delete();

            $this->recalculateInvoiceStatus($payment->invoice()->lockForUpdate()->first());
        });
    }

    /**
     * Apply a waiver (scholarship, discount, hardship, etc.) to an
     * invoice.
     *
     * @throws FeeException
     */
    public function applyWaiver(Invoice $invoice, float $amount, string $reasonType, ?string $reason, int $approvedBy): FeeWaiver
    {
        return DB::transaction(function () use ($invoice, $amount, $reasonType, $reason, $approvedBy): FeeWaiver {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $balance = (float) $invoice->balance;

            if ($amount > $balance + 0.001) {
                throw FeeException::waiverExceedsBalance(number_format($amount, 2), number_format($balance, 2));
            }

            $waiver = FeeWaiver::create([
                'invoice_id'  => $invoice->id,
                'amount'      => $amount,
                'reason_type' => $reasonType,
                'reason'      => $reason,
                'approved_by' => $approvedBy,
            ]);

            $this->recalculateInvoiceStatus($invoice->fresh());

            return $waiver;
        });
    }

    private function recalculateInvoiceStatus(Invoice $invoice): void
    {
        $paid   = (float) $invoice->payments()->sum('amount');
        $waived = (float) $invoice->waivers()->sum('amount');
        $total  = (float) $invoice->total_amount;
        $status = match (true) {
            $paid + $waived >= $total - 0.001 => 'paid',
            $paid + $waived > 0                => 'partially_paid',
            $invoice->due_date && $invoice->due_date->isPast() => 'overdue',
            default                             => 'unpaid',
        };

        $invoice->update(['amount_paid' => $paid, 'amount_waived' => $waived, 'status' => $status]);
    }

    // ── Expenses ─────────────────────────────────────────────────────────

    public function recordExpense(array $data, int $recordedBy): Expense
    {
        return Expense::create([...$data, 'recorded_by' => $recordedBy, 'status' => 'pending']);
    }

    /**
     * @throws FeeException
     */
    public function decideExpense(Expense $expense, bool $approve, int $decidedBy): Expense
    {
        if ($expense->status !== 'pending') {
            throw FeeException::expenseAlreadyDecided($expense->status);
        }

        $expense->update(['status' => $approve ? 'approved' : 'rejected', 'approved_by' => $decidedBy]);

        return $expense->fresh();
    }

    // ── Reporting ────────────────────────────────────────────────────────

    public function termFinancialSummary(int $termId): array
    {
        $invoices = Invoice::where('term_id', $termId)->get();
        $expenses = Expense::where('term_id', $termId)->approved()->sum('amount');

        return [
            'total_billed'   => number_format((float) $invoices->sum('total_amount'), 2, '.', ''),
            'total_collected'=> number_format((float) $invoices->sum('amount_paid'), 2, '.', ''),
            'total_waived'   => number_format((float) $invoices->sum('amount_waived'), 2, '.', ''),
            'total_outstanding' => number_format(
                (float) $invoices->sum('total_amount') - (float) $invoices->sum('amount_paid') - (float) $invoices->sum('amount_waived'),
                2, '.', ''
            ),
            'total_expenses' => number_format((float) $expenses, 2, '.', ''),
            'invoice_count'  => $invoices->count(),
            'paid_count'     => $invoices->where('status', 'paid')->count(),
            'overdue_count'  => $invoices->where('status', 'overdue')->count(),
        ];
    }

    private function generateInvoiceNumber(): string
    {
        $year = date('Y');
        $last = Invoice::where('invoice_number', 'like', "INV-{$year}-%")
            ->orderByDesc('invoice_number')->value('invoice_number');
        $seq = $last ? ((int) substr($last, -4)) + 1 : 1;

        return sprintf('INV-%s-%04d', $year, $seq);
    }

    private function generatePaymentReference(): string
    {
        $year = date('Y');
        $last = Payment::withTrashed()->where('payment_reference', 'like', "PAY-{$year}-%")
            ->orderByDesc('payment_reference')->value('payment_reference');
        $seq = $last ? ((int) substr($last, -5)) + 1 : 1;

        return sprintf('PAY-%s-%05d', $year, $seq);
    }
}
