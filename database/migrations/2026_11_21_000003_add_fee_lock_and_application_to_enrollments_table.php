<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an enrollment costs, frozen when it was made (ROADMAP Phase 3, ADR-013).
 *
 * `fee_structure_id` points at the price version in force at enrolment and
 * `fee_paisa` copies its total. A later version is a new row, so a price change
 * can never rewrite an agreed fee — and an invoice can always be traced back to
 * the version it was raised against.
 *
 * `application_id` is what makes conversion idempotent: one application becomes
 * at most one enrollment, so a rerun finds the row instead of admitting the same
 * person twice. It is nullable because staff can still enrol a student by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->foreignId('application_id')
                ->nullable()
                ->constrained('applications')
                ->nullOnDelete();

            $table->foreignId('fee_structure_id')
                ->nullable()
                ->constrained('fee_structures')
                ->restrictOnDelete();

            $table->unsignedBigInteger('fee_paisa')->nullable();

            $table->unique('application_id');
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->dropUnique(['application_id']);
            $table->dropConstrainedForeignId('application_id');
            $table->dropConstrainedForeignId('fee_structure_id');
            $table->dropColumn('fee_paisa');
        });
    }
};
