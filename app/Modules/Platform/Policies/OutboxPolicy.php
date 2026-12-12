<?php

declare(strict_types=1);

namespace App\Modules\Platform\Policies;

use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Policy;

/** Outbox policy (SECURITY.md §3.3).

 * Rules are the same ones used by `Outbox::visibleTo()`: the centralised
 * definition so the screen's list, the policy and any future export or API
 * all decide whose rows they can see the same way.
 *
 * `Gate::before` lets a super administrator past it.
 */
final class OutboxPolicy
{
    use HandlesAuthorization;

    /** Institute-level roles may act on any row. */
    public function before(User $user, string $ability): ?bool
    {
        return $user->isSuperAdmin() ? true : null;
    }

    /**
     * May retry work on this screen: a `dead` row or one still `retrying`, and
     * the row inside the actor's scope (SECURITY.md §3.3).
     */
    public function retry(User $user, Outbox $outbox): bool
    {
        return in_array($outbox->state, ['dead', 'retrying'], true)
            && $this->mayClear($user, $outbox);
    }

    /** May dismiss a dead row, inside the actor's scope. */
    public function dismiss(User $user, Outbox $outbox): bool
    {
        return $outbox->state === 'dead'
            && $this->mayClear($user, $outbox);
    }

    /** Place a null-branch row on a branch: institute-level only. */
    public function assignBranch(User $user, Outbox $outbox): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * The scope every action on the screen shares (SECURITY.md §3.3).
     *
     * The permission is the test, not the role: `branch_admin`,
     * `course_coordinator` and `support` all hold `learning.sync.retry`, and all
     * of them already reach the screen. The branch is the other test, because a
     * row's payload can name a student; a branchless actor holds nothing, and an
     * unplaced row is institute work. A super admin is already past it through
     * `before()`, and is one of the institute-level roles here as well.
     */
    private function mayClear(User $user, Outbox $outbox): bool
    {
        if ($user->hasAnyRole(User::INSTITUTE_LEVEL_ROLES)) {
            return true;
        }

        return $user->can('learning.sync.retry')
            && $user->branch_id !== null
            && $outbox->branch_id === $user->branch_id;
    }
}
