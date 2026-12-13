<?php

declare(strict_types=1);

namespace App\Modules\Academics\Policies;

use App\Modules\Academics\Models\AttendanceRecord;
use App\Modules\Academics\Models\TimetableSession;
use App\Modules\Platform\Models\User;

/**
 * Sessions inherit their branch from the batch, so the branch check goes
 * through the relation rather than a column of its own.
 */
final class TimetableSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('academics.session.manage');
    }

    public function view(User $user, TimetableSession $session): bool
    {
        return $user->can('academics.session.manage') && $this->withinBranch($user, $session);
    }

    public function create(User $user): bool
    {
        return $user->can('academics.session.manage');
    }

    public function update(User $user, TimetableSession $session): bool
    {
        return $this->view($user, $session) && ! AttendanceRecord::query()->where('session_id', $session->id)->exists();
    }

    public function delete(User $user, TimetableSession $session): bool
    {
        return $this->update($user, $session);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('academics.session.manage');
    }

    private function withinBranch(User $user, TimetableSession $session): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $session->batch?->branch_id;
    }
}
