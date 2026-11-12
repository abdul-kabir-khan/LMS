<?php

declare(strict_types=1);

namespace App\Modules\Platform\Concerns;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Scopes\BranchScope;
use App\Modules\Platform\Support\BranchContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marks a model as branch-scoped: queries are filtered to the active branch
 * and `branch_id` is filled in on create.
 *
 * @mixin Model
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope(new BranchScope);

        static::creating(function (Model $model): void {
            if ($model->getAttribute('branch_id') === null) {
                $branchId = app(BranchContext::class)->id();

                if ($branchId !== null) {
                    $model->setAttribute('branch_id', $branchId);
                }
            }
        });
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Run a callback with branch scoping suspended, returning its result.
     *
     * Implemented by suspending the context rather than removing the global
     * scope: the scope reads the context at query time, so every query inside
     * the callback is unscoped and the previous state is restored afterwards.
     *
     * Requires a `// @allow-cross-branch: <reason>` annotation at the call site.
     */
    public static function withoutBranchScope(callable $callback): mixed
    {
        return app(BranchContext::class)->runWithoutScope($callback);
    }
}
