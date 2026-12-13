<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Learning\Models\Enrollment;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

/** Enrollment sync status dashboard (ROADMAP Phase 5).
 * Shows sync success/failure per course with retry actions.
 */
final class SyncStatusController extends Controller
{
    /** Display the enrollment sync status dashboard.
     *
     * Visual report of sync success/failure per course:
     * - Pending enrolments waiting to sync
     * - Succeeded enrolments
     * - Failed enrolments with retry actions
     *
     * Retry buttons for dead outbox rows.
     * Shows which courses are actively syncing vs. errored.
     */
    public function index(Request $request): View
    {
        // Get pending sync count (outbox enrollment_push state = pending)
        $pendingCount = Outbox::where('entity_type', 'enrollment_push')
            ->where('state', 'pending')
            ->count();

        // Get succeeded count (outbox enrollment_push state = succeeded)
        $succeededCount = Outbox::where('entity_type', 'enrollment_push')
            ->where('state', 'succeeded')
            ->count();

        // Get failed count (outbox enrollment_push state = failed/dead)
        $failedCount = Outbox::where('entity_type', 'enrollment_push')
            ->whereIn('state', ['failed', 'dead'])
            ->count();

        // Get failed enrolments with branch and student info, paginated
        $age = $request->query('age', 'any');
        $since = null;
        match ($age) {
            '1h' => $since = Carbon::now()->subHour(),
            '24h' => $since = Carbon::now()->subDay(),
            '7d' => $since = Carbon::now()->subWeek(),
            default => $since = null,
        };

        $query = Outbox::where('entity_type', 'enrollment_push')
            ->whereIn('state', ['failed', 'dead'])
            ->with(['branch', 'dismissedBy']);

        if ($since) {
            $query->where('dead_at', '<=', $since);
        }

        $failedEnrolments = $query
            ->orderByDesc('dead_at')
            ->paginate(25)
            ->withQueryString();

        return view('platform.enrollment-sync-dashboard', compact(
            'pendingCount',
            'succeededCount',
            'failedCount',
            'failedEnrolments',
            'age',
        ));
    }
}
