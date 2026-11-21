<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Splits the officer's notes into what the applicant sees and what stays in-house.
 *
 * `notes` was written for the decision email, but officers were also using it for
 * remarks meant for colleagues. `notes` remains the applicant-facing text (emailed
 * and shown on the status page); `internal_notes` is staff-only and is never sent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admission_decisions', function (Blueprint $table): void {
            $table->text('internal_notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('admission_decisions', function (Blueprint $table): void {
            $table->dropColumn('internal_notes');
        });
    }
};
