<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admission decisions (DATA_MODEL.md §3.2, ROADMAP Phase 3).
 *
 * A decision is kept as its own row rather than columns on `applications`: it is
 * the record of who decided what and why, and the reason code outlives any later
 * change to the status machine. The application carries only the resulting status.
 *
 * The unique index on `application_id` is the real duplicate guard. The action
 * also checks the status under a row lock, but a check is only a read; the index
 * is what makes a second decision impossible even if two officers submit at once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admission_decisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();

            $table->string('decision', 20);
            $table->string('reason_code', 40);
            $table->text('notes')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at');

            $table->timestamps();

            // One decision per application, ever: re-deciding would rewrite what
            // the applicant was told.
            $table->unique('application_id');
            $table->index(['decision', 'decided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_decisions');
    }
};
