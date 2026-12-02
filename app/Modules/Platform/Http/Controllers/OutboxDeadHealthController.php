<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\DeadJobReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Per-branch dead-job probe (ADR-008).
 *
 * `/health` already degrades on a dead row, but only with an institute-wide
 * count: it cannot say which branch stopped syncing, how long its oldest job
 * has been dead, or whether the retry ladder is being exhausted. This answers
 * those questions and answers 503 when a branch is over the threshold, so a
 * deploy gate, uptime check or on-call alert can act on it.
 *
 * The body names every branch's dead work, so the route's `learning.sync.retry`
 * permission is not enough on its own: a branch role could hold it and still
 * must not read another branch's counts. Only an institute-level actor does.
 *
 * Both the response and the failure are uncacheable: a cached 200 would outlive
 * the outage it exists to report.
 */
final class OutboxDeadHealthController
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $user instanceof User && $user->hasAnyRole(User::INSTITUTE_LEVEL_ROLES),
            403,
        );

        $report = DeadJobReport::fromConfig();

        return response()->json(
            $report->toArray(),
            $report->isBreached() ? 503 : 200,
            [
                'Cache-Control' => 'no-store',
                'X-Robots-Tag' => 'noindex',
            ],
        );
    }
}
