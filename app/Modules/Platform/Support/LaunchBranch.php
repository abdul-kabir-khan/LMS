<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

use App\Modules\Platform\Models\Branch;

/**
 * The branch the public site speaks for.
 *
 * A visitor has no branch context, so public pages resolve the configured launch
 * branch and fall back to the oldest active branch. This is deliberately not the
 * request's BranchContext: that is set per authenticated user (ADR-010).
 */
final class LaunchBranch
{
    public function current(): Branch
    {
        $code = (string) config('institute.default_branch_code', 'MAIN');

        return Branch::query()
            ->where('is_active', true)
            ->where('code', $code)
            ->first()
            ?? Branch::query()->where('is_active', true)->orderBy('id')->firstOrFail();
    }
}
