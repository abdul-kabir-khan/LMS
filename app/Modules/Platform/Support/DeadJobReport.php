<?php

declare(strict_types=1);

namespace App\Modules\Platform\Support;

use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Dead outbox rows, grouped by branch (ADR-008).
 *
 * The Integration Issues screen is pull-only: a branch can accumulate dead
 * Moodle jobs and nobody notices until someone opens it. This report is the
 * push side — a count, the oldest dead age and the highest attempt count per
 * branch, so a schedule or a probe can say "this branch has stopped syncing"
 * without a person looking.
 *
 * It is one grouped read over `outbox`, not a query per branch: the screen's
 * own filters already read the same rows, and a report that scanned per branch
 * would grow with the institute. A row with no branch is institute-level work
 * (the backfill could not place it), so it is reported under one bucket rather
 * than being dropped — the point of the report is that nothing is invisible.
 *
 * Age is measured from `dead_at`, falling back to `created_at` for a row that
 * died before the column existed. `retry_count` is the attempts actually spent,
 * which is the cheap signal for whether the retry ladder is working: a branch
 * whose buckets sit at `MAX_ATTEMPTS` is exhausting the ladder, while one with
 * dead rows at a lower count means something else marked them dead.
 */
final class DeadJobReport
{
    /** The bucket a row with no branch is reported in. */
    public const UNASSIGNED = 'Unassigned (institute-wide)';

    /** @var list<array<string, mixed>>|null One grouped read per report. */
    private ?array $buckets = null;

    public function __construct(
        private readonly int $countLimit,
        private readonly int $ageLimitSeconds,
    ) {}

    /** Build a report at the thresholds in `config/outbox.php`. */
    public static function fromConfig(): self
    {
        return new self(
            (int) config('outbox.dead_count_limit', 0),
            (int) config('outbox.dead_age_minutes', 60) * 60,
        );
    }

    /**
     * One bucket per branch that has dead rows, worst first.
     *
     * `count(*)` and `max(retry_count)` are aggregates the database computes;
     * `min(coalesce(dead_at, created_at))` is the oldest row and therefore the
     * longest a branch has been stuck. Grouping by the nullable column keeps
     * the unassigned rows as one bucket on both SQLite and Postgres.
     *
     * @return list<array{
     *     branch_id: int|null,
     *     branch: string,
     *     count: int,
     *     oldest_dead_at: string|null,
     *     oldest_age_seconds: int,
     *     max_attempts: int,
     *     breached: bool
     * }>
     */
    public function buckets(): array
    {
        return $this->buckets ??= $this->read();
    }

    /** Dead rows across every branch. */
    public function total(): int
    {
        return array_sum(array_column($this->buckets(), 'count'));
    }

    /** Whether any branch is over the count limit or older than the age limit. */
    public function isBreached(): bool
    {
        foreach ($this->buckets() as $bucket) {
            if ($bucket['breached']) {
                return true;
            }
        }

        return false;
    }

    /**
     * The report as a JSON-ready body.
     *
     * `status` is derived from the buckets rather than passed in, so a caller
     * cannot publish "ok" for a report that is breached.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $buckets = $this->buckets();
        $breached = $this->isBreached();

        return [
            'status' => $breached ? 'alerting' : 'ok',
            'breached' => $breached,
            'total' => $this->total(),
            'oldest_age_seconds' => $buckets === [] ? 0 : (int) max(array_column($buckets, 'oldest_age_seconds')),
            'thresholds' => [
                'count_limit' => $this->countLimit,
                'age_seconds' => $this->ageLimitSeconds,
            ],
            'buckets' => $buckets,
        ];
    }

    /** A compact age for a console table: `2d 3h`, `1h 30m`, `45m 5s`, `9s`. */
    public static function humanAge(int $seconds): string
    {
        $seconds = max(0, $seconds);

        if ($seconds >= 86400) {
            return intdiv($seconds, 86400).'d '.intdiv($seconds % 86400, 3600).'h';
        }

        if ($seconds >= 3600) {
            return intdiv($seconds, 3600).'h '.intdiv($seconds % 3600, 60).'m';
        }

        if ($seconds >= 60) {
            return intdiv($seconds, 60).'m '.($seconds % 60).'s';
        }

        return $seconds.'s';
    }

    /**
     * @return list<array{
     *     branch_id: int|null,
     *     branch: string,
     *     count: int,
     *     oldest_dead_at: string|null,
     *     oldest_age_seconds: int,
     *     max_attempts: int,
     *     breached: bool
     * }>
     */
    private function read(): array
    {
        /**
         * The aliases below exist only in this select, so they are not model
         * columns: spell them out here rather than on the model.
         *
         * @var Collection<int, Outbox&object{
         *     dead_count: int|string,
         *     max_attempts: int|string,
         *     oldest_dead_at: string|null
         * }> $rows
         */
        $rows = Outbox::query()
            ->where('state', 'dead')
            ->groupBy('branch_id')
            ->selectRaw('branch_id, count(*) as dead_count, max(retry_count) as max_attempts, min(coalesce(dead_at, created_at)) as oldest_dead_at')
            ->get();

        // A trashed branch still names its rows: the branch row survives a soft
        // delete, and calling those rows "institute-wide" would be the one thing
        // they are not.
        $names = Branch::withTrashed()
            ->whereIn('id', $rows->pluck('branch_id')->filter()->all())
            ->pluck('name', 'id');

        $now = now()->getTimestamp();

        $buckets = $rows->map(function ($row) use ($names, $now): array {
            $branchId = $row->branch_id === null ? null : (int) $row->branch_id;
            $oldest = $row->oldest_dead_at === null ? null : Carbon::parse((string) $row->oldest_dead_at);

            // Timestamps, not diffInSeconds: the arithmetic is an int on every
            // dialect, and Carbon's signed diff would turn a future-stamped row
            // into a negative age.
            $age = $oldest === null ? 0 : max(0, $now - $oldest->getTimestamp());
            $count = (int) $row->dead_count;

            return [
                'branch_id' => $branchId,
                'branch' => $branchId === null
                    ? self::UNASSIGNED
                    : (string) ($names[$branchId] ?? 'Branch #'.$branchId),
                'count' => $count,
                'oldest_dead_at' => $oldest?->toIso8601String(),
                'oldest_age_seconds' => $age,
                'max_attempts' => (int) $row->max_attempts,
                'breached' => $count > $this->countLimit || $age > $this->ageLimitSeconds,
            ];
        });

        // Worst first, so the command's table and the probe's JSON both lead
        // with the branch to look at. The label breaks ties deterministically.
        return $buckets
            ->sortBy([
                ['count', 'desc'],
                ['oldest_age_seconds', 'desc'],
                ['branch', 'asc'],
            ])
            ->values()
            ->all();
    }
}
