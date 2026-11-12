<?php

declare(strict_types=1);

namespace App\Modules\Platform\Policies;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;

/**
 * Authorization for branches (SECURITY.md §3.2).
 *
 * Branch creation and deletion are institute-level operations, so they are
 * restricted to super administrators. Everyone else may only read their own
 * branch.
 */
final class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('platform.branch.view');
    }

    public function view(User $user, Branch $branch): bool
    {
        return $user->can('platform.branch.view') && $this->withinBranch($user, $branch);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() && $user->can('platform.branch.create');
    }

    public function update(User $user, Branch $branch): bool
    {
        if ($user->isSuperAdmin()) {
            return $user->can('platform.branch.update');
        }

        return $user->can('platform.setting.manage') && $user->branch_id === $branch->id;
    }

    public function delete(User $user, Branch $branch): bool
    {
        // Deleting a branch would orphan students and finances; super admin only.
        return $user->isSuperAdmin() && $user->branch_id !== $branch->id;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Branch $branch): bool
    {
        return $user->isSuperAdmin();
    }

    public function forceDelete(User $user, Branch $branch): bool
    {
        return false;
    }

    private function withinBranch(User $user, Branch $branch): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $branch->id;
    }
}
