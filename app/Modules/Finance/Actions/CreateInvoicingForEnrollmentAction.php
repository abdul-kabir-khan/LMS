<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Services\FinanceService;
use Carbon\CarbonInterface;

/**
 * Assigns the fee for an enrollment and issues its invoice in one step.
 *
 * Idempotent: re-running for the same enrollment returns the existing invoice
 * rather than duplicating it (FR-FIN-04). The invoice is the authoritative
 * record of what the student owes; the fee assignment is the snapshot it is
 * derived from (ADR-011, ADR-013).
 */
final class CreateInvoicingForEnrollmentAction
{
    public function __construct(
        private readonly FinanceService $finance,
    ) {}

    public function handle(
        Enrollment $enrollment,
        bool $issue = true,
        ?CarbonInterface $issuedAt = null,
        ?CarbonInterface $dueDate = null,
        ?int $installments = null,
    ): Invoice {
        $assignment = $this->finance->assignFeeFor($enrollment);

        $hasDiscount = $assignment->hasDiscount();

        if ($hasDiscount) {
            $invoice = $this->finance->generateInvoice(
                $enrollment,
                $issue,
                $issuedAt,
                $dueDate,
                $assignment->plan['key'] ?? 'full',
                $installments,
            );
        } else {
            $invoice = $this->finance->generateInvoice(
                $enrollment,
                $issue,
                $issuedAt,
                $dueDate,
                'full',
                $installments,
            );
        }

        return $invoice;
    }
}
