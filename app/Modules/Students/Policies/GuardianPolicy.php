<?php

declare(strict_types=1);

namespace App\Modules\Students\Policies;

use App\Modules\Platform\Models\User;
use App\Modules\Students\Models\Guardian;

/**
 * Guardian details are contact data for a student's family, so they follow the
 * student permission and are scoped to the branch that owns the record.
 */
final class GuardianPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('students.student.view');
    }

    public function view(User $user, Guardian $guardian): bool
    {
        return $user->can('students.student.view') && $this->withinBranch($user, $guardian);
    }

    public function create(User $user): bool
    {
        return $user->can('students.student.update');
    }

    public function update(User $user, Guardian $guardian): bool
    {
        return $user->can('students.student.update') && $this->withinBranch($user, $guardian);
    }

    public function delete(User $user, Guardian $guardian): bool
    {
        return $user->can('students.student.update') && $this->withinBranch($user, $guardian);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('students.student.update');
    }

    public function restore(User $user, Guardian $guardian): bool
    {
        return $user->can('students.student.update') && $this->withinBranch($user, $guardian);
    }

    public function forceDelete(User $user, Guardian $guardian): bool
    {
        return false;
    }

    private function withinBranch(User $user, Guardian $guardian): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $guardian->branch_id;
    }
}
