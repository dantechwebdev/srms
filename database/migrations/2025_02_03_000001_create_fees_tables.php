<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fees and financial management, scoped to Nigerian school operating
 * conventions: fees are charged per term (not just per session), per class
 * (different classes typically pay different amounts), with named
 * categories (tuition, PTA levy, textbooks, uniform, etc.) so a school's
 * invoice can itemize rather than showing one lump sum.
 *
 * `fee_structures` defines what a class owes for a given term/category.
 * `invoices` + `invoice_items` represent what a specific student owes for a
 * term (generated from the applicable fee structures, but stored as its own
 * record so a later fee-structure change never silently rewrites a student's
 * already-issued invoice — the same "snapshot, don't re-derive" discipline
 * the report-card engine already uses for exactly this reason).
 * `payments` records money actually received against an invoice.
 * `waivers` records discounts/scholarships applied to an invoice, kept
 * separate from payments so the audit trail distinguishes "money paid" from
 * "amount forgiven" — both reduce the outstanding balance, but they are not
 * the same fact and must not be conflated in a financial record.
 *
 * No payment gateway is assumed or hardcoded; `payments.channel` and
 * `payments.gateway_reference` are free-form so Paystack, Flutterwave, bank
 * transfer, or cash can all be recorded through the same table without a
 * schema change, and a real gateway integration can be added later behind
 * the `PaymentGateway` contract (see app/Contracts/PaymentGateway.php)
 * without touching this schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique()->comment('e.g. Tuition, PTA Levy, Textbooks, Uniform');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('fee_structures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_category_id')->constrained('fee_categories')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('school_classes')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained('terms')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->boolean('is_mandatory')->default(true);
            $table->timestamps();

            $table->unique(['fee_category_id', 'class_id', 'term_id'], 'fee_structure_unique');
            $table->index(['class_id', 'term_id']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 30)->unique();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('term_id')->constrained('terms')->cascadeOnDelete();
            $table->decimal('total_amount', 12, 2)->comment('Sum of invoice_items at issue time');
            $table->decimal('amount_paid', 12, 2)->default(0)->comment('Denormalized running total, kept in sync by FeeService');
            $table->decimal('amount_waived', 12, 2)->default(0);
            $table->enum('status', ['unpaid', 'partially_paid', 'paid', 'overdue', 'cancelled'])
                  ->default('unpaid')->index();
            $table->date('due_date')->nullable();
            $table->foreignId('generated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['student_id', 'term_id']);
            $table->index(['term_id', 'status']);
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->foreignId('fee_category_id')->nullable()->constrained('fee_categories')->nullOnDelete();
            $table->string('description', 255);
            $table->decimal('amount', 12, 2);
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_reference', 40)->unique();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->enum('channel', ['cash', 'bank_transfer', 'card', 'online', 'other'])->default('cash');
            $table->string('gateway_reference', 150)->nullable()
                  ->comment('External reference from a payment gateway, if applicable');
            $table->date('paid_on');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['invoice_id', 'paid_on']);
        });

        Schema::create('fee_waivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->enum('reason_type', ['scholarship', 'discount', 'staff_ward', 'hardship', 'other'])->default('other');
            $table->text('reason')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['invoice_id']);
        });

        // Basic expense tracking (Section 23 of the mandate) — deliberately
        // simple; this is not intended to become a general ledger.
        Schema::create('expense_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_category_id')->constrained('expense_categories')->cascadeOnDelete();
            $table->foreignId('term_id')->nullable()->constrained('terms')->nullOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('description', 255);
            $table->date('incurred_on');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reference_document')->nullable()->comment('Path to a receipt/invoice scan, if attached');
            $table->softDeletes();
            $table->timestamps();

            $table->index(['term_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('expense_categories');
        Schema::dropIfExists('fee_waivers');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('fee_structures');
        Schema::dropIfExists('fee_categories');
    }
};
