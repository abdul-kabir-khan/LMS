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

    /** May retry a dead row: only institute-level or the actor's own branch, and only if the row is dead. */
    public function retry(User $user, Outbox $outbox): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if (! $user instanceof User) {
            return false;
        }

        if ($user->hasAnyRole(User::INSTITUTE_LEVEL_ROLES)) {
            return true;
        }

        // Row must be in 'dead' state to be retried.
        if ($outbox->state !== 'dead') {
            return false;
        }

        // Branch admins may retry rows in their own branch.
        // Other staff (instructor, etc.) cannot retry even within their branch.
        return $user->hasRole('branch_admin')
            && $outbox->branch_id === $user->branch_id;
    }

    /** May dismiss a dead row: only institute-level or the actor's own branch, and only if the row is dead. */
    public function dismiss(User $user, Outbox $outbox): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if (! $user instanceof User) {
            return false;
        }

        if ($user->hasAnyRole(User::INSTITUTE_LEVEL_ROLES)) {
            return true;
        }

        // Row must be in 'dead' state to be dismissed.
        if ($outbox->state !== 'dead') {
            return false;
        }

        // Branch admins may dismiss rows in their own branch.
        // Other staff (instructor, etc.) cannot dismiss even within their branch.
        return $user->hasRole('branch_admin')
            && $outbox->branch_id === $user->branch_id;
    }

    /** May assign a branch to a null-branch row: institute-level only. */
    public function assignBranch(User $user, Outbox $outbox): bool
    {
        return $user->isSuperAdmin();
    }
}
