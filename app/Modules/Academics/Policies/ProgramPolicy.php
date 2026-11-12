<?php

declare(strict_types=1);

namespace App\Modules\Academics\Policies;

use App\Modules\Academics\Models\Program;
use App\Modules\Platform\Models\User;

/**
 * Programs are institute-wide reference data, so the permission is not branch
 * specific; `academics.course.manage` is the catalog-management ability.
 */
final class ProgramPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('academics.course.manage');
    }

    public function view(User $user, Program $program): bool
    {
        return $user->can('academics.course.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('academics.course.manage');
    }

    public function update(User $user, Program $program): bool
    {
        return $user->can('academics.course.manage');
    }

    public function delete(User $user, Program $program): bool
    {
        return $user->can('academics.course.manage');
    }

    /** Bulk deletion is allowed only where single deletion is. */
    public function deleteAny(User $user): bool
    {
        return $user->can('academics.course.manage');
    }

    public function restore(User $user, Program $program): bool
    {
        return $user->can('academics.course.manage');
    }

    public function forceDelete(User $user, Program $program): bool
    {
        return false;
    }
}
