<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fourth money slice: a numbered receipt for a payment (ROADMAP Phase 4).
 *
 * The receipt number is allocated from the platform sequence, so it is unique and
 * sequential per branch per year (FR-FIN-07). One payment has at most one receipt,
 * which is what makes issuing idempotent; the PDF itself is an ordinary file row so
 * its bytes live on a disk rather than in the database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receipts', function (Blueprint $table): void {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('payment_id')->unique()->constrained('payments')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('plt_branches')->restrictOnDelete();
            $table->foreignId('pdf_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->date('issued_at');
            $table->timestamps();

            $table->index(['branch_id', 'issued_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
