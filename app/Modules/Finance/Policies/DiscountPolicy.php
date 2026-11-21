<?php

declare(strict_types=1);

namespace App\Modules\Finance\Policies;

use App\Modules\Finance\Models\Discount;
use App\Modules\Platform\Models\User;

/**
 * Discount requests are branch-scoped through their enrollment. Anyone who can see
 * the enrollment can request a discount; only staff with `finance.discount.approve`
 * can approve or reject one (ROADMAP Phase 4: discounts and scholarships with approval).
 */
final class DiscountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('finance.invoice.view');
    }

    public function view(User $user, Discount $discount): bool
    {
        return $user->can('finance.invoice.view') && $this->withinBranch($user, $discount);
    }

    public function create(User $user): bool
    {
        return $user->can('finance.discount.request');
    }

    public function update(User $user, Discount $discount): bool
    {
        // Once created, a request's monetary fields are not edited; only the status
        // transitions through approve/reject, which are their own permissions.
        return false;
    }

    public function approve(User $user, Discount $discount): bool
    {
        return $user->can('finance.discount.approve') && $this->withinBranch($user, $discount);
    }

    public function delete(User $user, Discount $discount): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Discount $discount): bool
    {
        return false;
    }

    private function withinBranch(User $user, Discount $discount): bool
    {
        return $user->isSuperAdmin()
            || $user->branch_id === $discount->enrollment->branch_id;
    }
}
