<?php

declare(strict_types=1);

namespace App\Modules\Finance\Policies;

use App\Modules\Finance\Models\Invoice;
use App\Modules\Platform\Models\User;

/**
 * Invoices are financial history: they are viewed and managed by branch staff and
 * accountants, never deleted. Settling one happens through a recorded payment (see
 * recordPayment); voiding is staff work and is refused once money has been taken.
 */
final class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('finance.invoice.view');
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->can('finance.invoice.view') && $this->withinBranch($user, $invoice);
    }

    public function create(User $user): bool
    {
        return $user->can('finance.invoice.manage');
    }

    public function update(User $user, Invoice $invoice): bool
    {
        return $user->can('finance.invoice.manage') && $this->withinBranch($user, $invoice);
    }

    /** Recording a payment takes money, so it needs the payment permission. */
    public function recordPayment(User $user, Invoice $invoice): bool
    {
        return $user->can('finance.payment.record') && $this->withinBranch($user, $invoice);
    }

    /** A receipt is issued for money already taken, so it follows the payment right. */
    public function issueReceipt(User $user, Invoice $invoice): bool
    {
        return $user->can('finance.payment.record') && $this->withinBranch($user, $invoice);
    }

    /** Voiding removes the invoice from what the student owes; it needs manage rights. */
    public function void(User $user, Invoice $invoice): bool
    {
        return $user->can('finance.invoice.manage') && $this->withinBranch($user, $invoice);
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Invoice $invoice): bool
    {
        return false;
    }

    private function withinBranch(User $user, Invoice $invoice): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $invoice->branch_id;
    }
}
