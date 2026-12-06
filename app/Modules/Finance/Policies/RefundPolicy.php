<?php

declare(strict_types=1);

namespace App\Modules\Finance\Policies;

use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Refund;
use App\Modules\Platform\Models\User;

/**
 * Refunds take money back out, so they need the refund rights on top of the
 * branch check, and the approver must be someone other than the requester
 * (FR-FIN-08, SECURITY.md separation of duties).
 */
final class RefundPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('finance.invoice.view');
    }

    public function view(User $user, Refund $refund): bool
    {
        return $user->can('finance.invoice.view') && $this->withinBranch($user, $refund);
    }

    public function request(User $user, Payment $payment): bool
    {
        return $user->can('finance.refund.request') && $this->withinBranch($user, $payment);
    }

    public function approve(User $user, Refund $refund): bool
    {
        return $user->can('finance.refund.approve')
            && $this->withinBranch($user, $refund)
            && $refund->requested_by !== $user->getKey();
    }

    /**
     * The refunds table asks the Gate for `approveRefund`, and Gate resolves an
     * ability to the policy method *of the same name*: with only `approve()`
     * defined, every approve click was authorised against a method that does not
     * exist and was therefore refused.
     */
    public function approveRefund(User $user, Refund $refund): bool
    {
        return $this->approve($user, $refund);
    }

    private function withinBranch(User $user, Payment|Refund $subject): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $subject->branch_id;
    }
}
