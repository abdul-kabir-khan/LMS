<?php

declare(strict_types=1);

namespace App\Modules\Platform\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Holds domain actions that must be drained by workers (ADR-008).
 *
 * Every write that has an external dependency (Moodle WS, payment gateway,
 * email transport) must leave an outbox row in the same database transaction.
 * Workers claim rows with `SELECT … FOR UPDATE SKIP LOCKED` and process them
 * one at a time, marking the state through `pending → processing → succeeded | retrying → dead`.
 *
 * A `dead` row requires staff action from the Integration Issues screen, which
 * either re-queues it or moves it to `dismissed` with the reason and actor kept.
 * Dismissed rows leave the dead list but stay readable on the same screen
 * (`?state=dismissed`) until the retention window prunes them, so "why was this
 * abandoned, and by whom" can still be answered later.
 *
 * A row belongs to the branch of the record it acts on (`branch_id`), and the
 * screen is scoped to it — the payload can name a student. `visibleTo()` is the
 * single definition of that scope, shared by the list and the policy. The model
 * deliberately has no branch global scope: the drain must claim work from every
 * branch, and it runs without an authenticated branch anyway.
 *
 * @property int|null $branch_id
 * @property Carbon|null $dismissed_at
 * @property string|null $dismiss_reason
 * @property int|null $dismissed_by
 * @property int $id
 * @property string $entity_type
 * @property int $entity_id
 * @property string $action
 * @property int $priority
 * @property string $state
 * @property array<string, mixed>|null $payload
 * @property string $idempotency_key
 * @property int $retry_count
 * @property Carbon|null $claim_at
 * @property Carbon|null $next_attempt_at
 * @property Carbon|null $failed_at
 * @property string|null $last_error
 * @property Carbon|null $dead_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class Outbox extends Model
{
    use MassPrunable;

    /**
     * Attempts a row gets before it needs a human.
     *
     * The worker, the claim and the screen share this one number: they used to
     * carry their own (the worker marked dead at 5, the claim stopped at 6, and
     * a row landing on 6 was neither claimed nor shown), which is how rows got
     * stranded between two thresholds.
     *
     * It is one more than the ladder, because the last delay is followed by a
     * final attempt: a row that fails {@see self::MAX_ATTEMPTS} times is dead.
     */
    public const MAX_ATTEMPTS = 7;

    /**
     * How long to wait after each failed attempt, in minutes.
     *
     * One attempt a minute with six attempts spent the whole budget in about six
     * minutes, so any Moodle outage longer than that killed every queued row and
     * filled the screen with work that was never broken. The ladder makes an
     * outage a delay instead: the first retries are quick, then hours, then a
     * day. `MAX_ATTEMPTS` is one more than the number of steps.
     *
     * The docblock in the ADR used to promise this ladder while the code did
     * something else; `next_attempt_at` is what makes the promise true.
     */
    public const RETRY_DELAYS_MINUTES = [1, 5, 15, 60, 360, 1440];

    /**
     * States a worker may claim.
     *
     * `retrying` is a row whose attempt failed but which still has attempts
     * left — leaving it out would strand every row that fails once.
     *
     * `failed` used to be here for rows the old worker wrote before it gave up.
     * Nothing writes it any more and the hardening migration moves those rows to
     * `retrying`, so keeping it here would only hide rows nobody produces.
     */
    public const CLAIMABLE_STATES = ['pending', 'retrying'];

    /** States whose work is over; nothing will ever act on them again. */
    public const TERMINAL_STATES = ['succeeded', 'dismissed'];

    /**
     * States in which the exact work a key names is still owed.
     *
     * `processing` and `retrying` are included on purpose: a second enqueue
     * while the first attempt is running, or waiting out its backoff, must not
     * schedule a parallel delivery.
     */
    public const LIVE_STATES = ['pending', 'processing', 'retrying'];

    /** Entity types about a branch's student; `enqueue()` refuses these without a `branch_id`. */
    public const BRANCH_SCOPED_ENTITY_TYPES = ['enrollment_push', 'enrollment_revocation', 'user_mapping'];

    /** A delivered or dismissed row is kept this long for audit, then pruned. */
    public const PRUNE_AFTER_DAYS = 90;

    /** Default order: oldest first, within a priority band. */
    public const PRIORITY_NORMAL = 0;

    /**
     * A revocation jumps ahead of a normal push.
     *
     * Claim order is FIFO by `created_at`, so a large backfill of pushes would
     * otherwise delay every revocation behind it — and a student who has left
     * keeps Moodle access for as long as that backlog lasts.
     */
    public const PRIORITY_URGENT = 100;

    /**
     * How long a claimed row may stay `processing` before it is presumed lost.
     *
     * A worker that dies between the claim commit and the outcome write leaves
     * its row `processing` with nobody owning it: no claim reads `processing`,
     * so without this the row would stay claimed for good and the work would
     * silently disappear.
     */
    public const STALE_CLAIM_MINUTES = 15;

    protected $table = 'outbox';

    public $timestamps = true;

    protected $guarded = [];

    protected $casts = [
        'id' => 'integer',
        'entity_type' => 'string',
        'branch_id' => 'integer',
        'action' => 'string',
        'priority' => 'integer',
        'state' => 'string',

        // Handlers receive the payload as an array. Without this cast the
        // column came back as a JSON string, so `$payload['enrollment_id']`
        // failed no matter how the producer wrote the row.
        'payload' => 'array',

        'idempotency_key' => 'string',
        'retry_count' => 'integer',
        'claim_at' => 'datetime',
        'next_attempt_at' => 'datetime',
        'failed_at' => 'datetime',
        'last_error' => 'string',
        'dead_at' => 'datetime',
        'dismissed_at' => 'datetime',
        'dismiss_reason' => 'string',
        'dismissed_by' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** The record this row acts on, resolved from `entity_type`/`entity_id`.
     *
     * @return MorphTo<Model, $this>
     */
    public function entity(): MorphTo
    {
        return $this->morphTo('entity', 'entity_type', 'entity_id');
    }

    /**
     * The branch whose work the row is, for the Integration Issues screen.
     *
     * The model has no branch global scope (the drain claims every branch), so
     * the screen scopes its own query and reads this only to say whose work a
     * row is. A trashed branch still names itself: its rows keep `branch_id`
     * until the branch is hard-deleted.
     *
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withTrashed();
    }

    /**
     * The actor who dismissed the row, for the Dismissed list.
     *
     * The reason and the actor are the only record of why the work was
     * abandoned, so the screen shows both rather than leaving the columns
     * unreadable. The relation is not scoped: it names a colleague who already
     * acted inside the reader's branch.
     *
     * @return BelongsTo<User, $this>
     */
    public function dismissedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dismissed_by');
    }

    /**
     * Rows this actor may read, and therefore act on (SECURITY.md §3.3).
     *
     * Institute-level roles read every branch; a branch role reads only its own;
     * an actor with no branch reads nothing. An actor this model cannot identify
     * as a `User` — a guest or a future token identity — gets the same answer as
     * a branchless one: "see everything" is the wrong default for a list whose
     * payload names students.
     *
     * One definition on purpose: the screen's list, the policy and any future
     * export or API must not each decide whose rows they can see.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, mixed $actor): void
    {
        if (! $actor instanceof User) {
            $query->whereRaw('1 = 0');

            return;
        }

        if ($actor->hasAnyRole(User::INSTITUTE_LEVEL_ROLES)) {
            return;
        }

        if ($actor->branch_id === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where('branch_id', $actor->branch_id);
    }

    /**
     * Enqueue one unit of work, once.
     *
     * The idempotency key is required and the column is unique, so a producer
     * that runs twice (a retried request, a re-dispatched listener) records the
     * operation once instead of scheduling a second external delivery.
     *
     * "Once" covers only the work still owed ({@see self::LIVE_STATES}). A row
     * that has finished is a past occurrence, and returning it would drop the
     * new call: the student re-enrolled after an outage, the enrolment withdrawn
     * a second time. It keeps its history under `superseded:{id}` and the key
     * moves to a new row. The cost is that a genuine duplicate of already
     * delivered work is delivered again; handlers are idempotent at the Moodle
     * side, and ADR-008 records the trade-off.
     *
     * A branch-scoped row must name the branch of the record it acts on: there
     * is no fallback to the acting request's `BranchContext`, which is null for
     * institute-level actors and would leave the row invisible to that branch.
     * Rows of {@see self::BRANCH_SCOPED_ENTITY_TYPES} without one are refused.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function enqueue(array $attributes): self
    {
        $entityType = $attributes['entity_type'] ?? null;

        if (
            in_array($entityType, self::BRANCH_SCOPED_ENTITY_TYPES, true)
            && ($attributes['branch_id'] ?? null) === null
        ) {
            throw new InvalidArgumentException(
                "An outbox row of type [{$entityType}] must name the branch of the record it acts on; "
                    .'the acting branch context is not a substitute.',
            );
        }

        $key = $attributes['idempotency_key'] ?? null;

        if (! is_string($key) || $key === '') {
            throw new InvalidArgumentException(
                'An outbox row needs an idempotency key; without one a replay becomes a second external delivery.',
            );
        }

        $existing = self::query()->where('idempotency_key', $key)->first();

        if ($existing !== null && in_array($existing->state, self::LIVE_STATES, true)) {
            return $existing;
        }

        $existing?->forceFill([
            'idempotency_key' => 'superseded:'.$existing->id,
            'last_error' => trim(
                ($existing->last_error === null ? '' : $existing->last_error.' | ')
                .'Superseded by a new occurrence of ['.$key.'].',
            ),
        ])->save();

        try {
            return self::create($attributes);
        } catch (UniqueConstraintViolationException) {
            // Another writer won the race; its row is the work this call meant
            // to queue.
            return self::query()->where('idempotency_key', $key)->firstOrFail();
        }
    }

    /**
     * Claim the next row for one worker and leave it `processing`.
     *
     * The claim and the state change are one transaction on purpose. `FOR
     * UPDATE` outside a transaction is released as the statement ends, so two
     * workers would both read the same `pending` row and process it twice;
     * inside one, the row stays locked until the claim commits as `processing`.
     * `SKIP LOCKED` then lets a second worker take the next row immediately
     * instead of waiting for the first to finish its external call.
     *
     * Rows abandoned mid-flight are reclaimed first (see `reclaimStale`), so a
     * crashed worker's row is handed to a live one instead of being stranded.
     *
     * A row whose retry delay has not elapsed is skipped: it is not ready yet,
     * and claiming it would spend an attempt before the external system had the
     * time it was given.
     *
     * Rows already attempted by the current run are excluded (`$excludeIds`).
     * A failed row goes back to `retrying`, which is claimable, so without that
     * exclusion one run would claim it again a moment later and spend the whole
     * attempt budget before its external system had a chance to recover.
     *
     * The connection is a parameter so a worker (or a test) can claim on a
     * connection other than the model's default.
     *
     * @param  list<int>  $excludeIds
     */
    public static function claimNext(?string $connection = null, array $excludeIds = []): ?self
    {
        $claimed = self::resolveConnection($connection)->transaction(function () use ($connection, $excludeIds): ?self {
            self::reclaimStale($connection);
            self::strandExhausted($connection);

            $claimable = self::on($connection)
                ->whereIn('state', self::CLAIMABLE_STATES)
                ->where(function (Builder $query): void {
                    $query->whereNull('next_attempt_at')
                        ->orWhere('next_attempt_at', '<=', now());
                });

            if ($excludeIds !== []) {
                $claimable->whereNotIn('id', $excludeIds);
            }

            /** @var self|null $row */
            $row = $claimable
                ->orderByDesc('priority')
                ->orderBy('created_at')
                ->orderBy('id')
                ->lock('for update skip locked')
                ->first();

            $row?->markProcessing();

            return $row;
        });

        return $claimed instanceof self ? $claimed : null;
    }

    /**
     * Take back rows whose worker never recorded an outcome.
     *
     * A `processing` row older than STALE_CLAIM_MINUTES has no owner: the
     * worker that claimed it died — or the container was restarted — before it
     * could write `succeeded`, `retrying` or `dead`. Nobody else can claim it,
     * so the work would be lost while the screen showed nothing wrong.
     *
     * The attempt counts as spent, because the worker did claim the row: going
     * through `recordFailure` means a row that keeps killing its worker still
     * runs out of attempts and lands `dead`, where staff can see it. Rows a
     * claim transaction is holding right now are skipped, so this never
     * contends with a claim in flight.
     *
     * The reclaimed row is retried immediately rather than after a backoff
     * step: it has already waited out the lease, and the run that reclaimed it
     * should be the run that finishes the work.
     *
     * The window is the budget for one external call. A worker whose call
     * outlives it is presumed dead and its row is retried; `idempotency_key` is
     * what keeps that replay safe (the handler must tolerate being called twice
     * for one row — see ADR-008).
     *
     * `claim_at` is always set: `markProcessing` is the only writer of a
     * `processing` state and stamps both columns in one statement, so a row
     * without a time to age does not exist.
     */
    private static function reclaimStale(?string $connection = null): void
    {
        $stale = self::on($connection)
            ->where('state', 'processing')
            ->whereNotNull('claim_at')
            ->where('claim_at', '<=', now()->subMinutes(self::STALE_CLAIM_MINUTES))
            ->lock('for update skip locked')
            ->get();

        foreach ($stale as $row) {
            $row->recordFailure(
                'The worker that claimed this row at '.$row->claim_at?->toIso8601String()
                .' never recorded an outcome; the claim was reclaimed after '.self::STALE_CLAIM_MINUTES
                .' minutes and the work was retried.',
                retryImmediately: true,
            );
        }
    }

    /**
     * Retire rows that have used every attempt but are still claimable.
     *
     * Such a row is claimed by nobody and shown to nobody — exactly the state
     * the old thresholds left behind. Sweeping before each claim turns them into
     * `dead`, which is what puts them on the Integration Issues screen.
     *
     * The threshold is the same MAX_ATTEMPTS the worker uses, and it must stay
     * that way: the claim itself no longer filters on `retry_count`, so this
     * sweep is the only thing stopping an exhausted row from being claimed
     * again. Lowering it would also swallow the single attempt the Integration
     * Issues screen grants on retry (`retry_count = MAX_ATTEMPTS - 1`), turning
     * that click into an immediate return to `dead`.
     */
    private static function strandExhausted(?string $connection = null): void
    {
        self::on($connection)
            ->whereIn('state', self::CLAIMABLE_STATES)
            ->where('retry_count', '>=', self::MAX_ATTEMPTS)
            ->update([
                'state' => 'dead',
                'dead_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function markProcessing(): void
    {
        $this->forceFill([
            'state' => 'processing',
            'claim_at' => now(),
        ])->save();
    }

    public function markSucceeded(): void
    {
        $this->forceFill([
            'state' => 'succeeded',
            'next_attempt_at' => null,
        ])->save();
    }

    /**
     * Record a failed attempt: `retrying` while attempts remain, `dead` once the
     * last one is spent (which is what puts the row on the Integration Issues
     * screen for a human).
     *
     * One method decides that, so the worker's threshold and the claim's can no
     * longer disagree — the split between them was the bug.
     *
     * The reason is stored on the row: the screen showed dead rows with no
     * explanation, so the only evidence was a log line an operator had to go
     * looking for.
     */
    public function recordFailure(?string $error = null, bool $retryImmediately = false): void
    {
        $attempts = $this->retry_count + 1;
        $exhausted = $attempts >= self::MAX_ATTEMPTS;

        // Unreachable while the two constants agree; a test asserts they do.
        $delay = self::RETRY_DELAYS_MINUTES[$attempts - 1] ?? self::RETRY_DELAYS_MINUTES[count(self::RETRY_DELAYS_MINUTES) - 1];

        $this->forceFill([
            'state' => $exhausted ? 'dead' : 'retrying',
            'retry_count' => $attempts,
            'failed_at' => now(),
            'last_error' => $error === null ? $this->last_error : Str::limit($error, 1000),
            'next_attempt_at' => match (true) {
                $exhausted => null,
                $retryImmediately => now(),
                default => now()->addMinutes($delay),
            },
            'dead_at' => $exhausted ? now() : null,
        ])->save();
    }

    /**
     * Rows whose work is finished and whose retention period has passed.
     *
     * Nothing pruned the table before, so every delivered row stayed forever and
     * the claim's scan grew with the product's whole history. Dead rows are
     * never pruned: they are the record of a failure nobody has dealt with yet.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()
            ->whereIn('state', self::TERMINAL_STATES)
            ->where('created_at', '<=', now()->subDays(self::PRUNE_AFTER_DAYS));
    }
}
