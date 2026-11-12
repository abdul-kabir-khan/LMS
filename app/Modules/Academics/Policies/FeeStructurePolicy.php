<?php

declare(strict_types=1);

namespace App\Modules\Academics\Policies;

use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Platform\Models\User;

/**
 * Fee structures are financial records: only roles holding
 * `finance.fee_structure.manage` may touch them, and only for their branch.
 * They are never hard deleted — history is what invoices reference.
 */
final class FeeStructurePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('finance.fee_structure.manage');
    }

    public function view(User $user, FeeStructure $feeStructure): bool
    {
        return $user->can('finance.fee_structure.manage')
            && $this->withinBranch($user, $feeStructure);
    }

    public function create(User $user): bool
    {
        return $user->can('finance.fee_structure.manage');
    }

    public function update(User $user, FeeStructure $feeStructure): bool
    {
        // Versions are immutable once saved; a correction is a new version.
        return false;
    }

    public function delete(User $user, FeeStructure $feeStructure): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, FeeStructure $feeStructure): bool
    {
        return false;
    }

    public function forceDelete(User $user, FeeStructure $feeStructure): bool
    {
        return false;
    }

    private function withinBranch(User $user, FeeStructure $feeStructure): bool
    {
        return $user->isSuperAdmin()
            || $user->branch_id === $feeStructure->course?->branch_id;
    }
}
