<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Policies;

use App\Modules\Admissions\Models\Application;
use App\Modules\Platform\Models\User;

/**
 * Applications are read-only to staff: they are created by the applicant and
 * changed only by a decision, which has its own ability. Deciding is a privileged
 * action and is audited by the model observers.
 */
final class ApplicationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('admissions.application.view');
    }

    public function view(User $user, Application $application): bool
    {
        return $user->can('admissions.application.view') && $this->withinBranch($user, $application);
    }

    public function decide(User $user, Application $application): bool
    {
        return $user->can('admissions.application.decide') && $this->withinBranch($user, $application);
    }

    /** Applications arrive through the public form, never from the panel. */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Application $application): bool
    {
        return false;
    }

    public function delete(User $user, Application $application): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Application $application): bool
    {
        return false;
    }

    private function withinBranch(User $user, Application $application): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $application->branch_id;
    }
}
