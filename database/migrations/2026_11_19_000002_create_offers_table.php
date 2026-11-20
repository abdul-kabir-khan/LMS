<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Offers (DATA_MODEL.md §3.2, FR-ADM-06, ROADMAP Phase 3).
 *
 * An approval does not admit anyone: it earns an offer, and the offer is where
 * the intake (batch) is chosen. The row therefore carries the batch as well as
 * the deadline, and `seat_held` is what the batch's capacity counts until the
 * offer is declined, expired or turned into an enrollment.
 *
 * One offer per application, ever: an application whose offer expired is closed
 * rather than re-offered by quietly moving the deadline, so the applicant can
 * always be told what deadline they were actually given.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();

            $table->timestamp('expires_at');
            $table->boolean('seat_held')->default(true);
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('declined_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('declined_at')->nullable();
            $table->timestamp('released_at')->nullable();

            $table->timestamps();

            $table->unique('application_id');
            // The expiry job reads exactly this: held seats that have run out.
            $table->index(['seat_held', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offers');
    }
};
