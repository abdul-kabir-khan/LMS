<?php

declare(strict_types=1);

namespace App\Modules\Platform\Scopes;

use App\Modules\Platform\Support\BranchContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Restricts every query on a branch-scoped model to the active branch.
 *
 * Applied through the BelongsToBranch trait; the context is null only for
 * super administrators and console runs.
 *
 * @implements Scope<Model>
 */
final class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $branchId = app(BranchContext::class)->id();

        if ($branchId === null) {
            return;
        }

        $builder->where($model->qualifyColumn('branch_id'), $branchId);
    }
}
