<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Policies;

use App\Modules\Admissions\Models\Application;
use App\Modules\Platform\Models\User;

/**
 * Applications are read-only to staff: they are created by the applicant and
 * changed only by a decision or an offer, each with its own ability. Both are
 * privileged actions and are audited by the model observers.
 *
 * There is deliberately no create, update or delete ability: the resource has no
 * page that would use them, and Laravel denies an ability a policy omits.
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

    /** Issuing an offer is the same weight of staff decision as approving. */
    public function offer(User $user, Application $application): bool
    {
        return $user->can('admissions.application.decide') && $this->withinBranch($user, $application);
    }

    private function withinBranch(User $user, Application $application): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $application->branch_id;
    }
}
