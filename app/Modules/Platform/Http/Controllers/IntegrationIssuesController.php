<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Integration Issues screen: view and clear dead outbox jobs (ADR-008).
 *
 * Workers mark a row `dead` after its retries are exhausted. Staff either
 * re-queue it (`pending`, with one attempt left) or dismiss it (`dismissed`,
 * with the reason and actor kept). A dismissed row leaves the dead list and no
 * worker will claim it again, but it stays readable on this screen's Dismissed
 * tab (`?state=dismissed`) until retention prunes it: without that, the reason
 * and the actor would be written and never seen again. Only a `dead` row is
 * actionable here; the dismissed list is read-only.
 *
 * The list used to be a fixed `take(50)` with no error text, so the fifty-first
 * dead row was invisible and the reason a row died lived only in the log. It is
 * paginated, filterable and shows `last_error`; selection is by checkbox so a
 * burst of failures is one action rather than fifty.
 *
 * The screen is branch-scoped (SECURITY.md §3.3): a row's payload can name a
 * student. The rule is not defined here: `Outbox::visibleTo()` decides which
 * rows an actor may read and `OutboxPolicy` decides whether a row may be
 * retried or dismissed, so an export or API reads and acts on the same rows.
 * Another branch's row is 404 here, for a single action and for a bulk
 * selection alike.
 *
 * A row the branch backfill could not place has no branch, so only an
 * institute-level role can see it — including a dead job about a branch's
 * student whose enrolment row is gone. Those rows can be filtered (`none`) and
 * placed on a branch, audited, after which the branch can act on its own work.
 */
final class IntegrationIssuesController extends Controller
{
    /** Rows per page: enough to clear a burst, small enough to stay readable. */
    public const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'state' => ['nullable', 'in:dead,retrying,dismissed'],
            'entity_type' => ['nullable', 'string', 'max:100'],
            'branch' => ['nullable', 'string', 'regex:/^(none|\\d+)$/'],
            'age' => ['nullable', 'in:any,1h,24h,7d'],
        ]);

        $user = $request->user();

        // Three lists of the same rows under one scope: failed work that still
        // has attempts left, dead work waiting for a human, and what staff gave
        // up on. One screen on purpose: a separate page would need the scope,
        // the branch filter and the placement rules copied, and could drift from
        // them. A failed row is listed because it is the early warning — it is
        // absent from the dead list, so its reason was only in the log.
        $state = $filters['state'] ?? 'dead';
        $showingDismissed = $state === 'dismissed';
        $showingFailed = $state === 'retrying';

        // Each list is ordered, aged and cut off by the moment its work ended.
        $endedAt = match ($state) {
            'dismissed' => 'dismissed_at',
            'retrying' => 'failed_at',
            default => 'dead_at',
        };

        $query = Outbox::query()
            ->with(['branch', 'dismissedBy'])
            ->where('state', $state)
            ->visibleTo($user)
            ->orderByDesc($endedAt)
            ->orderByDesc('id');

        if (($filters['entity_type'] ?? null) !== null) {
            $query->where('entity_type', $filters['entity_type']);
        }

        // Applied after the actor scope, so a branch role can narrow within its
        // own branch but never reach another one. `none` selects the rows the
        // backfill could not place; it can only narrow, since a null branch is
        // already invisible to every branch role.
        $branchFilter = $filters['branch'] ?? null;
        $unassignedFilter = $branchFilter === 'none';

        if ($unassignedFilter) {
            $query->whereNull('branch_id');
        } elseif ($branchFilter !== null) {
            $query->where('branch_id', (int) $branchFilter);
        }

        $since = $this->sinceFor($filters['age'] ?? 'any');

        if ($since !== null) {
            $query->where($endedAt, '<=', $since);
        }

        $deadJobs = $query->paginate(self::PER_PAGE)->withQueryString();

        // The filter must not list a type that exists only in another branch.
        $entityTypes = Outbox::query()
            ->where('state', $state)
            ->visibleTo($user)
            ->distinct()
            ->orderBy('entity_type')
            ->pluck('entity_type');

        // Only an institute-level reader has more than one branch to choose
        // from; a branch role is already narrowed, so it gets no control.
        $instituteLevel = $user instanceof User && $user->hasAnyRole(User::INSTITUTE_LEVEL_ROLES);

        $branches = collect();
        $assignableBranches = collect();

        if ($instituteLevel) {
            $branchIds = Outbox::query()
                ->where('state', $state)
                ->whereNotNull('branch_id')
                ->distinct()
                ->pluck('branch_id');

            $branches = Branch::withTrashed()
                ->whereIn('id', $branchIds)
                ->orderBy('name')
                ->pluck('name', 'id');

            // Every live branch is a possible home for an unplaced row, even one
            // no other dead row mentions.
            $assignableBranches = Branch::query()->orderBy('name')->pluck('name', 'id');
        }

        // Retention is shown, not enforced here: a dismissed row is deleted
        // (`MassPrunable`) this many days after it was queued.
        $retentionDays = Outbox::PRUNE_AFTER_DAYS;

        // The variable keeps its name: the tests read `deadJobs` off the view,
        // and it is the same paginator either way.
        return view('platform.integration-issues.index', compact(
            'deadJobs',
            'entityTypes',
            'branches',
            'assignableBranches',
            'instituteLevel',
            'unassignedFilter',
            'filters',
            'showingDismissed',
            'showingFailed',
            'state',
            'retentionDays',
        ));
    }

    /** Re-queue a dead row for exactly one more attempt, or nudge a failed one.
     *
     * Resetting the counter to zero gave a poison row a fresh six attempts on
     * every click, so it could never stay dead and staff could not tell a fixed
     * job from one that keeps failing. One attempt puts the row straight back on
     * this screen if it fails again, while a genuine outage that is over now
     * still clears on that attempt.
     *
     * The retry delay is cleared as well: staff clicked because the cause is
     * fixed, so waiting out a backoff step would only delay the answer.
     *
     * A failed (`retrying`) row is different: its attempts are not spent, so
     * the click only skips the wait for its next turn. The state and the attempt
     * count stay as they are; the next drain claims it because nothing holds it
     * back.
     */
    public function retry(Request $request, Outbox $job): RedirectResponse
    {
        $this->authorizeAction($request, $job, 'retry');

        // Conditional, like the bulk path and `assignBranch()`: the row was
        // `dead` or `retrying` when this request loaded it, but a second click
        // or a dismissal may have won in between. Writing through the
        // already-loaded model would let both requests report success and could
        // resurrect a row someone dismissed. Zero affected rows means this
        // request lost, which answers the same 404 a finished row always does.
        if ($job->state === 'retrying') {
            $released = Outbox::query()
                ->whereKey($job->getKey())
                ->where('state', 'retrying')
                ->update(['next_attempt_at' => null, 'updated_at' => now()]);

            abort_if($released === 0, 404);

            app(AuditLogger::class)->log(
                'outbox.retried',
                $job,
                ['state' => 'retrying'],
                ['state' => 'retrying', 'next_attempt_at' => null],
            );

            return back()->with('status', 'Job released for the next sync run.');
        }

        $requeued = Outbox::query()
            ->whereKey($job->getKey())
            ->where('state', 'dead')
            ->update([
                'state' => 'pending',
                'dead_at' => null,
                'next_attempt_at' => null,
                'retry_count' => Outbox::MAX_ATTEMPTS - 1,
            ]);

        abort_if($requeued === 0, 404);

        // Audited like branch placement, and only after the write won: a request
        // that lost the race changed nothing, so it must not claim an entry.
        app(AuditLogger::class)->log(
            'outbox.retried',
            $job,
            ['state' => 'dead'],
            ['state' => 'pending', 'retry_count' => Outbox::MAX_ATTEMPTS - 1],
        );

        return back()->with('status', 'Job re-queued for one more attempt.');
    }

    public function dismiss(Request $request, Outbox $job): RedirectResponse
    {
        $this->authorizeAction($request, $job, 'dismiss');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        // Conditional for the same reason as `retry()`: a dismissal racing a
        // retry must not overwrite the state that won, and the loser answers 404.
        $dismissed = Outbox::query()
            ->whereKey($job->getKey())
            ->where('state', 'dead')
            ->update([
                'state' => 'dismissed',
                'dismissed_at' => now(),
                'dismiss_reason' => $validated['reason'],
                'dismissed_by' => Auth::id(),
            ]);

        abort_if($dismissed === 0, 404);

        app(AuditLogger::class)->log(
            'outbox.dismissed',
            $job,
            ['state' => 'dead'],
            [
                'state' => 'dismissed',
                'dismiss_reason' => $validated['reason'],
                'dismissed_by' => Auth::id(),
            ],
        );

        return back()->with('status', 'Job dismissed.');
    }

    /** Place an unassigned dead row on a branch (SECURITY.md §3.3).
     *
     * The backfill leaves `branch_id` null for an enrolment that no longer exists
     * and for every non-enrolment type, and a null row is institute-level only —
     * so the branch whose student a job is about could not act on its own work.
     * Assignment is the one way to place such a row, and it is institute-level
     * only: the branch decides who can see the payload.
     *
     * The write is a conditional update rather than `$job->update()`: the contract
     * is "assign an unassigned row", and `Gate::before` lets a super administrator
     * past the policy, so the condition has to hold in the database, where two
     * assignments of the same row cannot both win.
     */
    public function assignBranch(Request $request, Outbox $job): RedirectResponse
    {
        $this->authorizeAction($request, $job, 'assignBranch');

        $validated = $request->validate([
            'branch_id' => [
                'required',
                'integer',
                // A trashed branch is institutional history and cannot own work.
                Rule::exists('plt_branches', 'id')->whereNull('deleted_at'),
            ],
        ]);

        $assigned = Outbox::query()
            ->whereKey($job->getKey())
            ->whereNull('branch_id')
            ->where('state', 'dead')
            ->update(['branch_id' => (int) $validated['branch_id']]);

        abort_if($assigned === 0, 404);

        $branch = Branch::query()->findOrFail((int) $validated['branch_id']);

        app(AuditLogger::class)->log(
            'outbox.branch_assigned',
            $job,
            ['branch_id' => null],
            ['branch_id' => $branch->id],
            $branch->id,
        );

        return back()->with('status', 'Job assigned to '.$branch->name.'.');
    }

    /** Re-queue every selected dead row, one attempt each. */
    public function bulkRetry(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'jobs' => ['required', 'array', 'min:1'],
            'jobs.*' => ['integer'],
        ]);

        // Selecting an id from another branch is silently dropped rather than
        // acted on: the same rule as a direct action, which answers 404.
        $ids = Outbox::query()
            ->whereIn('id', $validated['jobs'])
            ->where('state', 'dead')
            ->visibleTo($request->user())
            ->pluck('id')
            ->all();

        $count = Outbox::query()
            ->whereIn('id', $ids)
            ->where('state', 'dead')
            ->update([
                'state' => 'pending',
                'dead_at' => null,
                'next_attempt_at' => null,
                'retry_count' => Outbox::MAX_ATTEMPTS - 1,
                'updated_at' => now(),
            ]);

        // One entry per row, with the single-row action name, so a job's
        // history reads the same however it was cleared.
        $this->auditMovedRows(
            Outbox::query()->whereIn('id', $ids)->where('state', 'pending')->get(),
            'outbox.retried',
            ['state' => 'pending', 'retry_count' => Outbox::MAX_ATTEMPTS - 1],
        );

        return back()->with('status', $count.' job(s) re-queued for one more attempt.');
    }

    /** Dismiss every selected dead row, with one shared reason. */
    public function bulkDismiss(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'jobs' => ['required', 'array', 'min:1'],
            'jobs.*' => ['integer'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $ids = Outbox::query()
            ->whereIn('id', $validated['jobs'])
            ->where('state', 'dead')
            ->visibleTo($request->user())
            ->pluck('id')
            ->all();

        $count = Outbox::query()
            ->whereIn('id', $ids)
            ->where('state', 'dead')
            ->update([
                'state' => 'dismissed',
                'dismissed_at' => now(),
                'dismiss_reason' => $validated['reason'],
                'dismissed_by' => Auth::id(),
                'updated_at' => now(),
            ]);

        // Only the rows this request dismissed: a row another actor took first
        // is still dismissed, but that entry is theirs to own.
        $this->auditMovedRows(
            Outbox::query()
                ->whereIn('id', $ids)
                ->where('state', 'dismissed')
                ->where('dismissed_by', Auth::id())
                ->get(),
            'outbox.dismissed',
            [
                'state' => 'dismissed',
                'dismiss_reason' => $validated['reason'],
                'dismissed_by' => Auth::id(),
            ],
        );

        return back()->with('status', $count.' job(s) dismissed.');
    }

    /** Audit each row a bulk action moved, using the single-row action name.
     *
     * The caller passes the rows that are now in the state it wrote, so a row a
     * concurrent request took first — which the conditional update skipped — is
     * not credited here.
     *
     * @param  iterable<Outbox>  $rows
     * @param  array<string, mixed>  $after
     */
    private function auditMovedRows(iterable $rows, string $action, array $after): void
    {
        $logger = app(AuditLogger::class);

        foreach ($rows as $row) {
            $logger->log($action, $row, ['state' => 'dead'], $after);
        }
    }

    /** The cut-off a filter selects: rows whose work ended at least this long ago.
     *
     * "Age" is how long the row has been waiting for a human, which is what
     * makes an old dead row the one to look at first; on the Dismissed list the
     * same filter reads the moment the row was given up on.
     */
    private function sinceFor(string $age): ?Carbon
    {
        return match ($age) {
            '1h' => now()->subHour(),
            '24h' => now()->subDay(),
            '7d' => now()->subWeek(),
            default => null,
        };
    }

    /** Refuse a row the policy does not allow (SECURITY.md §3.3).
     *
     * A retry is for `dead` work or for a `retrying` row that still has
     * attempts left; every other action is for a `dead` row only. Anything
     * else is running, finished, or already dismissed: re-driving it would
     * replay an external call or resurrect a row someone gave up on. That check
     * is repeated outside the policy because `Gate::before` lets a super
     * administrator past it. A denial answers 404 rather than 403, so another
     * branch's row does not leak its existence.
     */
    private function authorizeAction(Request $request, Outbox $job, string $ability): void
    {
        $actionable = $ability === 'retry' ? ['dead', 'retrying'] : ['dead'];

        abort_unless(in_array($job->state, $actionable, true), 404);

        $user = $request->user();

        abort_unless($user instanceof User && $user->can($ability, $job), 404);
    }
}
