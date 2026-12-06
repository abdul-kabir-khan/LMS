<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Refunds with two-person approval (DATA_MODEL.md §3.5, FR-FIN-08, ROADMAP Phase 4).
 *
 * A refund names the payment it reverses, the amount, why it was asked for, who
 * asked and who approved, and when it was processed. Only an approved refund
 * posts ledger entries, and it issues one `CR-` credit receipt. That credit note
 * is a receipt row keyed by the refund (its `refund_id`), so a plain receipt is
 * identified by a null `refund_id` and a partial unique index keeps it to one
 * per payment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('plt_branches')->restrictOnDelete();
            $table->unsignedBigInteger('amount_paisa');
            $table->string('reason', 255);
            $table->enum('status', ['requested', 'approved', 'rejected'])->default('requested');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            // Refunds are reviewed and reported per payment and per branch-day.
            $table->index(['payment_id', 'status']);
            $table->index(['branch_id', 'processed_at']);
        });

        Schema::table('receipts', function (Blueprint $table): void {
            $table->dropUnique(['payment_id']);
        });

        Schema::table('receipts', function (Blueprint $table): void {
            $table->foreignId('refund_id')->nullable()->unique()->constrained('refunds')->restrictOnDelete();
        });

        $this->addOnePaymentReceiptPerPaymentIndex();
    }

    public function down(): void
    {
        $this->dropOnePaymentReceiptPerPaymentIndex();

        // SQLite refuses to drop a column while an index still covers it.
        Schema::table('receipts', function (Blueprint $table): void {
            $table->dropUnique(['refund_id']);
        });

        Schema::table('receipts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('refund_id');
        });

        Schema::table('receipts', function (Blueprint $table): void {
            $table->foreignId('payment_id')->unique()->change();
        });

        Schema::dropIfExists('refunds');
    }

    /**
     * A payment still has exactly one receipt; a credit receipt is keyed by its
     * refund instead. SQLite and Postgres both support partial unique indexes.
     */
    private function addOnePaymentReceiptPerPaymentIndex(): void
    {
        if (in_array(Schema::getConnection()->getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('CREATE UNIQUE INDEX receipts_payment_receipt_unique ON receipts (payment_id) WHERE refund_id IS NULL');
        }
    }

    private function dropOnePaymentReceiptPerPaymentIndex(): void
    {
        if (in_array(Schema::getConnection()->getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS receipts_payment_receipt_unique');
        }
    }
};
