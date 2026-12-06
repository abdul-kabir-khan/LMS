<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Installment schedule for an invoice (DATA_MODEL.md §3.5, FR-FIN-02).
 *
 * An invoice keeps its total and its final due date; the schedule is what ageing
 * and reminders read, because "when is this money late" is a per-installment
 * question. The rows sum to the invoice amount, sequence is ordered, and a
 * payment is applied to them in order.
 *
 * `reminded_at` is the reminder marker: an installment is reminded once, so a
 * repeated run cannot spam a guardian about the same due date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('installments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->date('due_date');
            $table->unsignedBigInteger('amount_paisa');
            $table->unsignedBigInteger('paid_paisa')->default(0);
            $table->enum('status', ['pending', 'partial', 'paid'])->default('pending');
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            // A schedule never repeats a sequence within one invoice.
            $table->unique(['invoice_id', 'sequence'], 'uq_installments_invoice_sequence');

            // Ageing walks unpaid rows by due date across all invoices.
            $table->index(['due_date', 'status'], 'ix_installments_due_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('installments');
    }
};
