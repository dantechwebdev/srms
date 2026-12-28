<?php

namespace Tests\Feature\Fees;

use App\DTO\IssueInvoiceDTO;
use App\DTO\RecordPaymentDTO;
use App\Enums\UserRole;
use App\Exceptions\FeeException;
use App\Models\AcademicSession;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FeeCategory;
use App\Models\FeeStructure;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Services\FeeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FeeServiceTest extends TestCase
{
    use RefreshDatabase;

    private FeeService $fees;
    private User $admin;
    private SchoolClass $class;
    private Term $term;
    private FeeCategory $tuition;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fees = app(FeeService::class);
        $this->admin = User::factory()->create(['role' => UserRole::LevelAdmin]);
        $this->class = SchoolClass::factory()->create(['name' => 'JSS1']);

        $session = AcademicSession::create(['name' => '2025/2026', 'start_year' => 2025, 'end_year' => 2026, 'is_current' => true]);
        $this->term = Term::create(['academic_session_id' => $session->id, 'name' => 'First Term', 'sequence' => 1, 'is_current' => true]);

        $this->tuition = FeeCategory::create(['name' => 'Tuition', 'is_active' => true]);
        FeeStructure::create(['fee_category_id' => $this->tuition->id, 'class_id' => $this->class->id, 'term_id' => $this->term->id, 'amount' => 50000, 'is_mandatory' => true]);
    }

    private function student(): Student
    {
        return Student::factory()->create(['class_id' => $this->class->id, 'status' => 'active']);
    }

    public function test_issuing_an_invoice_copies_fee_structures_into_items(): void
    {
        $student = $this->student();

        $invoice = $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));

        $this->assertEquals('50000.00', $invoice->total_amount);
        $this->assertEquals(1, $invoice->items()->count());
        $this->assertEquals('Tuition', $invoice->items()->first()->description);
        $this->assertEquals('unpaid', $invoice->status);
    }

    public function test_cannot_issue_a_second_invoice_for_the_same_student_and_term(): void
    {
        $student = $this->student();
        $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));

        $this->expectException(FeeException::class);
        $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));
    }

    public function test_cannot_issue_an_invoice_with_no_fee_structure_configured(): void
    {
        $otherClass = SchoolClass::factory()->create(['name' => 'JSS2']);
        $student = Student::factory()->create(['class_id' => $otherClass->id, 'status' => 'active']);

        $this->expectException(FeeException::class);
        $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));
    }

    public function test_editing_a_fee_structure_does_not_change_an_already_issued_invoice(): void
    {
        $student = $this->student();
        $invoice = $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));

        FeeStructure::where('class_id', $this->class->id)->where('term_id', $this->term->id)->update(['amount' => 90000]);

        $this->assertEquals('50000.00', $invoice->fresh()->total_amount);
    }

    public function test_bulk_class_invoicing_is_idempotent(): void
    {
        $this->student();
        $this->student();

        $first  = $this->fees->issueInvoicesForClass($this->class->id, $this->term->id, $this->admin->id);
        $second = $this->fees->issueInvoicesForClass($this->class->id, $this->term->id, $this->admin->id);

        $this->assertCount(2, $first);
        $this->assertCount(2, $second);
        $this->assertEquals(2, \App\Models\Invoice::count());
    }

    public function test_partial_payment_updates_balance_and_status(): void
    {
        $student = $this->student();
        $invoice = $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));

        $this->fees->recordPayment(new RecordPaymentDTO($invoice->id, 20000, 'cash', null, Carbon::today(), $this->admin->id, null));

        $invoice->refresh();
        $this->assertEquals('20000.00', $invoice->amount_paid);
        $this->assertEquals('30000.00', $invoice->balance);
        $this->assertEquals('partially_paid', $invoice->status);
    }

    public function test_full_payment_marks_invoice_paid(): void
    {
        $student = $this->student();
        $invoice = $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));

        $this->fees->recordPayment(new RecordPaymentDTO($invoice->id, 50000, 'bank_transfer', 'REF123', Carbon::today(), $this->admin->id, null));

        $this->assertEquals('paid', $invoice->fresh()->status);
        $this->assertEquals('0.00', $invoice->fresh()->balance);
    }

    public function test_payment_exceeding_balance_is_rejected(): void
    {
        $student = $this->student();
        $invoice = $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));

        $this->expectException(FeeException::class);
        $this->fees->recordPayment(new RecordPaymentDTO($invoice->id, 999999, 'cash', null, Carbon::today(), $this->admin->id, null));
    }

    public function test_second_payment_cannot_exceed_remaining_balance_after_first(): void
    {
        $student = $this->student();
        $invoice = $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));

        $this->fees->recordPayment(new RecordPaymentDTO($invoice->id, 40000, 'cash', null, Carbon::today(), $this->admin->id, null));

        $this->expectException(FeeException::class);
        $this->fees->recordPayment(new RecordPaymentDTO($invoice->id, 20000, 'cash', null, Carbon::today(), $this->admin->id, null));
    }

    public function test_voiding_a_payment_restores_the_balance_and_keeps_the_record(): void
    {
        $student = $this->student();
        $invoice = $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));
        $payment = $this->fees->recordPayment(new RecordPaymentDTO($invoice->id, 50000, 'cash', null, Carbon::today(), $this->admin->id, null));

        $this->assertEquals('paid', $invoice->fresh()->status);

        $this->fees->voidPayment($payment, 'entered against the wrong invoice');

        $invoice->refresh();
        $this->assertEquals('unpaid', $invoice->status);
        $this->assertEquals('0.00', $invoice->amount_paid);
        $this->assertSoftDeleted('payments', ['id' => $payment->id]);
        // The record itself is preserved, not erased, with the void reason appended.
        $this->assertStringContainsString('VOIDED', $payment->fresh()->notes);
    }

    public function test_voiding_without_a_reason_is_rejected(): void
    {
        $student = $this->student();
        $invoice = $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));
        $payment = $this->fees->recordPayment(new RecordPaymentDTO($invoice->id, 10000, 'cash', null, Carbon::today(), $this->admin->id, null));

        $this->expectException(FeeException::class);
        $this->fees->voidPayment($payment, '   ');
    }

    public function test_waiver_reduces_balance_and_can_fully_clear_an_invoice(): void
    {
        $student = $this->student();
        $invoice = $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));

        $this->fees->applyWaiver($invoice, 50000, 'scholarship', 'Full scholarship', $this->admin->id);

        $invoice->refresh();
        $this->assertEquals('paid', $invoice->status);
        $this->assertEquals('0.00', $invoice->balance);
    }

    public function test_waiver_exceeding_balance_is_rejected(): void
    {
        $student = $this->student();
        $invoice = $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));

        $this->expectException(FeeException::class);
        $this->fees->applyWaiver($invoice, 999999, 'discount', null, $this->admin->id);
    }

    public function test_payment_and_waiver_combine_toward_the_same_balance(): void
    {
        $student = $this->student();
        $invoice = $this->fees->issueInvoice(new IssueInvoiceDTO($student->id, $this->term->id, $this->admin->id, null));

        $this->fees->recordPayment(new RecordPaymentDTO($invoice->id, 30000, 'cash', null, Carbon::today(), $this->admin->id, null));
        $this->fees->applyWaiver($invoice, 20000, 'discount', null, $this->admin->id);

        $invoice->refresh();
        $this->assertEquals('paid', $invoice->status);
        $this->assertEquals('0.00', $invoice->balance);
    }

    public function test_expense_requires_approval_before_counting_toward_the_term_summary(): void
    {
        $category = ExpenseCategory::create(['name' => 'Utilities', 'is_active' => true]);
        $expense = $this->fees->recordExpense([
            'expense_category_id' => $category->id, 'term_id' => $this->term->id,
            'amount' => 15000, 'description' => 'Electricity bill', 'incurred_on' => today(),
        ], $this->admin->id);

        $this->assertEquals('pending', $expense->status);
        $this->assertEquals('0.00', $this->fees->termFinancialSummary($this->term->id)['total_expenses']);

        $this->fees->decideExpense($expense, true, $this->admin->id);

        $this->assertEquals('15000.00', $this->fees->termFinancialSummary($this->term->id)['total_expenses']);
    }

    public function test_expense_cannot_be_decided_twice(): void
    {
        $category = ExpenseCategory::create(['name' => 'Utilities', 'is_active' => true]);
        $expense = $this->fees->recordExpense([
            'expense_category_id' => $category->id, 'term_id' => $this->term->id,
            'amount' => 15000, 'description' => 'Electricity bill', 'incurred_on' => today(),
        ], $this->admin->id);

        $this->fees->decideExpense($expense, true, $this->admin->id);

        $this->expectException(FeeException::class);
        $this->fees->decideExpense($expense, false, $this->admin->id);
    }

    public function test_term_financial_summary_aggregates_across_students(): void
    {
        $a = $this->student();
        $b = $this->student();
        $invoiceA = $this->fees->issueInvoice(new IssueInvoiceDTO($a->id, $this->term->id, $this->admin->id, null));
        $invoiceB = $this->fees->issueInvoice(new IssueInvoiceDTO($b->id, $this->term->id, $this->admin->id, null));

        $this->fees->recordPayment(new RecordPaymentDTO($invoiceA->id, 50000, 'cash', null, Carbon::today(), $this->admin->id, null));
        $this->fees->recordPayment(new RecordPaymentDTO($invoiceB->id, 10000, 'cash', null, Carbon::today(), $this->admin->id, null));

        $summary = $this->fees->termFinancialSummary($this->term->id);

        $this->assertEquals('100000.00', $summary['total_billed']);
        $this->assertEquals('60000.00', $summary['total_collected']);
        $this->assertEquals('40000.00', $summary['total_outstanding']);
        $this->assertEquals(2, $summary['invoice_count']);
        $this->assertEquals(1, $summary['paid_count']);
    }
}
