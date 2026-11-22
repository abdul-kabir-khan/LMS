<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Second money slice: offline payments and the ledger they post to (ROADMAP Phase 4).
 *
 * A payment records money received against an issued invoice by an identified
 * collector. Every payment appends a `ledger_entries` row, which is the financial
 * truth reports are summed from (DATA_MODEL.md §3.5, FR-FIN-05, FR-FIN-11).
 *
 * Gateway payments, their `gateway_txn_id` idempotency key, receipt files and
 * refunds belong to later slices; their columns are added then, additively.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('plt_branches')->restrictOnDelete();
            $table->enum('method', ['cash', 'bank'])->default('cash');
            $table->unsignedBigInteger('amount_paisa');
            $table->dateTime('paid_at');
            $table->string('reference', 120);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // Collections are reported by day per branch and reconciled per invoice.
            $table->index(['invoice_id', 'paid_at']);
            $table->index(['branch_id', 'paid_at']);
        });

        // Append-only: rows are inserted once and never updated or deleted, so a
        // correction is a counter-entry rather than an edit (FR-FIN-11). There is
        // no updated_at for the same reason.
        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->date('entry_date');
            $table->enum('account', ['fee_revenue', 'refund', 'gateway_fee']);
            $table->unsignedBigInteger('debit_paisa')->default(0);
            $table->unsignedBigInteger('credit_paisa')->default(0);
            $table->string('reference_type', 100);
            $table->unsignedBigInteger('reference_id');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['entry_date', 'account']);
            $table->index(['reference_type', 'reference_id'], 'idx_ledger_reference');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('payments');
    }
};
