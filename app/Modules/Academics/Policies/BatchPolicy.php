<?php

declare(strict_types=1);

namespace App\Modules\Academics\Policies;

use App\Modules\Academics\Models\Batch;
use App\Modules\Platform\Models\User;

final class BatchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('academics.batch.manage');
    }

    public function view(User $user, Batch $batch): bool
    {
        return $user->can('academics.batch.manage') && $this->withinBranch($user, $batch);
    }

    public function create(User $user): bool
    {
        return $user->can('academics.batch.manage');
    }

    public function update(User $user, Batch $batch): bool
    {
        return $user->can('academics.batch.manage') && $this->withinBranch($user, $batch);
    }

    public function delete(User $user, Batch $batch): bool
    {
        return $user->can('academics.batch.manage') && $this->withinBranch($user, $batch);
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('academics.batch.manage');
    }

    public function restore(User $user, Batch $batch): bool
    {
        return $user->can('academics.batch.manage') && $this->withinBranch($user, $batch);
    }

    public function forceDelete(User $user, Batch $batch): bool
    {
        return false;
    }

    private function withinBranch(User $user, Batch $batch): bool
    {
        return $user->isSuperAdmin() || $user->branch_id === $batch->branch_id;
    }
}
