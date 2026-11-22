<?php

declare(strict_types=1);

namespace App\Modules\Finance\Policies;

use App\Modules\Finance\Models\Receipt;
use App\Modules\Platform\Models\User;

/**
 * Receipts are financial documents: they are listed and downloaded by anyone who
 * can see an invoice, and they are never created, edited or deleted by hand — a
 * receipt is issued for a payment, so its lifecycle belongs to the service.
 */
final class ReceiptPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('finance.invoice.view');
    }

    public function view(User $user, Receipt $receipt): bool
    {
        return $user->can('finance.invoice.view') && $this->withinBranch($user, $receipt);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Receipt $receipt): bool
    {
        return false;
    }

    public function delete(User $user, Receipt $receipt): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Receipt $receipt): bool
    {
        return false;
    }

    private function withinBranch(User $user, Receipt $receipt): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $receipt->branch_id;
    }
}
