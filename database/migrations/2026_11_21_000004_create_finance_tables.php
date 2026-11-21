<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * First money slice: fee assignment, discounts and invoices (ROADMAP Phase 4).
 *
 * Fee structures (the catalog price) are owned by Academics. This migration adds
 * the finance layer that turns an enrolled student's locked fee into an audited
 * invoice: a fee assignment snapshots the agreed amount and any approved discount,
 * an invoice is generated idempotently per enrollment + plan key, and its lines
 * are the authoritative breakdown (DATA_MODEL.md §3.5, ADR-011, ADR-013).
 *
 * Later slices add installments, payments, ledger entries, refunds and receipts.
 * This slice does not: it issues a single full-balance invoice and stops there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enrollment_id')->constrained('enrollments')->restrictOnDelete();
            $table->foreignId('fee_structure_id')->nullable()->constrained('fee_structures')->restrictOnDelete();
            $table->unsignedBigInteger('base_paisa');
            $table->unsignedBigInteger('discount_paisa')->default(0);
            $table->unsignedBigInteger('payable_paisa');
            $table->json('plan')->nullable();
            $table->timestamps();

            // One active fee assignment per enrollment for this slice; the plan key
            // is the natural idempotency anchor for invoices generated from it.
            $table->unique(['enrollment_id']);
            $table->index('base_paisa');
        });

        Schema::create('discounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enrollment_id')->constrained('enrollments')->restrictOnDelete();
            $table->enum('type', ['fixed', 'percent'])->default('fixed');
            $table->unsignedBigInteger('value_paisa')->default(0);
            $table->string('reason', 255)->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_note')->nullable();
            $table->timestamps();

            // A student has at most one pending discount request at a time.
            $table->unique(['enrollment_id', 'status', 'value_paisa'], 'uq_discounts_pending');
            $table->index(['enrollment_id', 'status']);
            $table->index('approved_by');
        });

        Schema::create('invoices', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('enrollment_id')->constrained('enrollments')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('plt_branches')->restrictOnDelete();
            $table->date('issued_at');
            $table->date('due_date');
            $table->unsignedBigInteger('amount_paisa');
            $table->enum('status', ['draft', 'issued', 'paid', 'void'])->default('draft');
            $table->string('plan_key', 60)->default('full');
            $table->timestamps();

            // Idempotent generation: re-running for the same enrollment + plan never
            // creates a second invoice (DATA_MODEL.md §3.5, FR-FIN-04).
            $table->unique(['enrollment_id', 'plan_key'], 'uq_invoices_enrollment_plan');
            $table->index(['branch_id', 'status', 'due_date']);
            $table->index('issued_at');
        });

        Schema::create('invoice_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
            $table->string('description', 255);
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_paisa');
            $table->unsignedBigInteger('total_paisa');
            $table->timestamps();

            $table->index('invoice_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('discounts');
        Schema::dropIfExists('fee_assignments');
    }
};
