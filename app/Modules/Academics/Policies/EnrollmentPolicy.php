<?php

declare(strict_types=1);

namespace App\Modules\Academics\Policies;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Platform\Models\User;

/**
 * Enrollment changes are roster changes: they are audited and scoped to the
 * branch that owns the row. Rows are never deleted — they move to `withdrawn` or
 * `cancelled` so attendance and fee history keep their parent.
 */
final class EnrollmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('academics.enrollment.manage');
    }

    public function view(User $user, Enrollment $enrollment): bool
    {
        return $user->can('academics.enrollment.manage') && $this->withinBranch($user, $enrollment);
    }

    public function create(User $user): bool
    {
        return $user->can('academics.enrollment.manage');
    }

    public function update(User $user, Enrollment $enrollment): bool
    {
        return $user->can('academics.enrollment.manage') && $this->withinBranch($user, $enrollment);
    }

    public function delete(User $user, Enrollment $enrollment): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Enrollment $enrollment): bool
    {
        return false;
    }

    private function withinBranch(User $user, Enrollment $enrollment): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $enrollment->branch_id;
    }
}
