<?php

declare(strict_types=1);

namespace App\Modules\Platform\Policies;

use App\Modules\Platform\Models\User;

/**
 * Authorization for staff and student accounts.
 *
 * Nobody may escalate their own roles, and nobody may delete themselves.
 */
final class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('platform.user.view');
    }

    public function view(User $user, User $model): bool
    {
        return $user->can('platform.user.view') && $this->withinBranch($user, $model);
    }

    public function create(User $user): bool
    {
        return $user->can('platform.user.create');
    }

    public function update(User $user, User $model): bool
    {
        if (! $user->can('platform.user.update') || ! $this->withinBranch($user, $model)) {
            return false;
        }

        // Editing your own record is allowed, but never to grant yourself roles.
        return $user->id !== $model->id;
    }

    public function delete(User $user, User $model): bool
    {
        return $user->can('platform.user.update')
            && $user->id !== $model->id
            && $this->withinBranch($user, $model);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, User $model): bool
    {
        return $user->isSuperAdmin();
    }

    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }

    /** Role assignment is a separate privilege from editing a profile. */
    public function assignRole(User $user, User $model): bool
    {
        return $user->can('platform.role.manage')
            && $user->id !== $model->id
            && $this->withinBranch($user, $model);
    }

    private function withinBranch(User $user, User $model): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $model->branch_id;
    }
}
