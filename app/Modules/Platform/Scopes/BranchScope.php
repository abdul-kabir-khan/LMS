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
 * Route model binding runs in the `web` middleware group and therefore before
 * the route-level `SetBranchContext`, so the context is still empty when a
 * `{mapping}`-style parameter is resolved. Without a fallback the binding would
 * be unscoped and a branch actor could reach another branch's row by URL.
 * The fallback reads the already-authenticated user (never re-querying, which
 * would recurse through this same scope) and honours the two cases that must
 * stay unscoped: an explicitly unscoped context (super administrators) and
 * institute-level actors.
 *
 * @implements Scope<Model>
 */
final class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(BranchContext::class);
        $branchId = $context->id();

        if ($branchId === null && ! $context->isUnscoped() && auth()->hasUser()) {
            /** @var Model|null $user */
            $user = auth()->user();

            if ($user instanceof Model) {
                $isInstituteLevel = method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin();
                $userBranchId = $user->getAttribute('branch_id');

                if (! $isInstituteLevel && $userBranchId !== null) {
                    $branchId = (int) $userBranchId;
                }
            }
        }

        if ($branchId === null) {
            return;
        }

        $builder->where($model->qualifyColumn('branch_id'), $branchId);
    }
}
