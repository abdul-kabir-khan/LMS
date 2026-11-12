<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Support\BranchContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Scopes the request to the authenticated user's branch (ADR-010).
 *
 * Super administrators act across branches; everyone else is pinned to their own.
 * Unauthenticated requests get no context and cannot reach scoped data anyway.
 */
final class SetBranchContext
{
    public function __construct(private readonly BranchContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null) {
            $this->context->clear();

            return $next($request);
        }

        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            // Super admins are intentionally unscoped; their actions are audited.
            $this->context->set(null);
        } else {
            $this->context->set($user->branch_id);
        }

        return $next($request);
    }
}
