<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Support\SchedulerHeartbeat;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Deployment/readiness probe (ARCHITECTURE.md §11).
 *
 * Database, Redis and object storage are *critical*: any failure returns 503 so
 * a deploy gate refuses to switch traffic. Moodle is not critical — the IMS must
 * keep accepting admissions and payments during an LMS outage (ADR-008), so a
 * Moodle failure degrades the status but still returns 200. The queue and the
 * scheduler are not critical either: a stalled worker delays mail and a stale
 * scheduler delays scheduled work, neither stops the app.
 */
final class HealthController
{
    /**
     * How long a job may sit unclaimed before we assume the worker is gone.
     * A busy worker drains a queue in well under a second, so a minute of
     * waiting means nobody is listening, not that the queue is busy.
     */
    private const QUEUE_WAIT_LIMIT_SECONDS = 60;

    /**
     * How long the oldest ready outbox row may sit unclaimed.
     *
     * The drain runs every minute, so a claimable row a few minutes old means no
     * run is reaching it — the exact silent non-draining ADR-008 was written to
     * prevent. A row waiting out its own retry delay is not ready and does not
     * count.
     */
    private const OUTBOX_WAIT_LIMIT_SECONDS = 300;

    /**
     * Dead rows allowed before health degrades.
     *
     * Zero: a dead row is work that stopped and needs a person, and the screen
     * existing is not the same as someone watching it.
     */
    private const OUTBOX_DEAD_LIMIT = 0;

    public function __invoke(): JsonResponse
    {
        $startedAt = microtime(true);

        $checks = [
            'database' => $this->checkDatabase(),
            'redis' => $this->checkRedis(),
            'storage' => $this->checkStorage(),
            'queue' => $this->checkQueue(),
            'scheduler' => $this->checkScheduler(),
            'outbox' => $this->checkOutbox(),
            'moodle' => $this->checkMoodle(),
        ];

        $criticalHealthy = true;
        $allHealthy = true;

        foreach ($checks as $check) {
            $allHealthy = $allHealthy && $check['ok'];

            if ($check['critical'] && ! $check['ok']) {
                $criticalHealthy = false;
            }
        }

        $status = match (true) {
            ! $criticalHealthy => 'unavailable',
            ! $allHealthy => 'degraded',
            default => 'ok',
        };

        return response()->json(
            [
                'status' => $status,
                'environment' => app()->environment(),
                'timestamp' => now()->toIso8601String(),
                'duration_ms' => round((microtime(true) - $startedAt) * 1000, 1),
                'checks' => $checks,
            ],
            $criticalHealthy ? 200 : 503,
            [
                'Cache-Control' => 'no-store',
                'X-Robots-Tag' => 'noindex',
            ],
        );
    }

    /** @return array{ok: bool, critical: bool, detail: string, ms: float} */
    private function checkDatabase(): array
    {
        $startedAt = microtime(true);

        try {
            DB::connection()->select('select 1');

            return $this->result(true, true, DB::connection()->getDriverName(), $startedAt);
        } catch (Throwable $e) {
            return $this->failed('database', true, $e, $startedAt);
        }
    }

    /**
     * Only probes Redis when a configured driver actually depends on it;
     * a file/array cache means Redis is not a dependency of this environment.
     *
     * @return array{ok: bool, critical: bool, detail: string, ms: float}
     */
    private function checkRedis(): array
    {
        $startedAt = microtime(true);

        $drivers = [
            config('cache.default'),
            config('session.driver'),
            config('queue.default'),
        ];

        if (! in_array('redis', $drivers, true)) {
            return $this->result(true, true, 'not configured for this environment', $startedAt);
        }

        try {
            $pong = Redis::connection()->ping();

            // phpredis returns bool, Predis returns "+PONG"; normalise so the
            // probe reports the same detail whichever client is configured.
            return $this->result(true, true, $pong === true ? 'PONG' : (string) $pong, $startedAt);
        } catch (Throwable $e) {
            return $this->failed('redis', true, $e, $startedAt);
        }
    }

    /**
     * A queued job that nobody claims is the quiet failure mode of the worker:
     * `docker compose ps` says "Up" while verification mail waits in Redis. The
     * oldest ready job's own `createdAt` is the age of the wait, so a job older
     * than {@see self::QUEUE_WAIT_LIMIT_SECONDS} means the worker died.
     *
     * Only the Redis queue is inspected: it is the driver this stack runs, and
     * other drivers do not expose the payload age without extra bookkeeping.
     *
     * @return array{ok: bool, critical: bool, detail: string, ms: float}
     */
    private function checkQueue(): array
    {
        $startedAt = microtime(true);
        $driver = (string) config('queue.default');

        if ($driver !== 'redis') {
            return $this->result(true, false, "driver '{$driver}' is not inspected", $startedAt);
        }

        $queue = (string) config('queue.connections.redis.queue', 'default');

        try {
            $payload = Redis::connection(config('queue.connections.redis.connection'))
                ->lindex('queues:'.$queue, 0);

            if (! is_string($payload)) {
                return $this->result(true, false, 'empty', $startedAt);
            }

            /** @var array{createdAt?: int|string} $job */
            $job = json_decode($payload, true) ?: [];
            $queuedAt = (int) ($job['createdAt'] ?? 0);

            // An undated payload is not evidence of a stall; without this guard
            // it would read as a wait measured from the epoch.
            if ($queuedAt <= 0) {
                return $this->result(true, false, 'oldest job has no readable age', $startedAt);
            }

            $waited = max(0, now()->getTimestamp() - $queuedAt);

            return $this->result(
                $waited <= self::QUEUE_WAIT_LIMIT_SECONDS,
                false,
                'oldest job waiting '.$waited.'s (limit '.self::QUEUE_WAIT_LIMIT_SECONDS.'s)',
                $startedAt,
            );
        } catch (Throwable $e) {
            return $this->failed('queue', false, $e, $startedAt);
        }
    }

    /**
     * A live `schedule:work` process says nothing about whether its ticks reach
     * the tasks. The loop stamps {@see SchedulerHeartbeat::CACHE_KEY} every
     * minute, so a timestamp older than {@see SchedulerHeartbeat::STALE_AFTER_SECONDS}
     * means scheduled work has stopped while the container still looks healthy.
     *
     * @return array{ok: bool, critical: bool, detail: string, ms: float}
     */
    private function checkScheduler(): array
    {
        $startedAt = microtime(true);

        try {
            $lastRunAt = SchedulerHeartbeat::lastRunAt();
        } catch (Throwable $e) {
            return $this->failed('scheduler', false, $e, $startedAt);
        }

        if ($lastRunAt === null) {
            return $this->result(true, false, 'no readable heartbeat', $startedAt);
        }

        $age = max(0, now()->getTimestamp() - $lastRunAt);

        return $this->result(
            $age <= SchedulerHeartbeat::STALE_AFTER_SECONDS,
            false,
            'last run '.$age.'s ago (limit '.SchedulerHeartbeat::STALE_AFTER_SECONDS.'s)',
            $startedAt,
        );
    }

    /**
     * Is the outbox actually draining, and has anything stopped for good?
     *
     * The queue check proves a worker exists; it says nothing about whether the
     * drain reaches the rows. Two numbers answer that: the age of the oldest row
     * that is ready now, and the count of rows that are past retrying.
     *
     * @return array{ok: bool, critical: bool, detail: string, ms: float}
     */
    private function checkOutbox(): array
    {
        $startedAt = microtime(true);

        try {
            $oldest = Outbox::query()
                ->whereIn('state', Outbox::CLAIMABLE_STATES)
                ->where(function ($query): void {
                    $query->whereNull('next_attempt_at')
                        ->orWhere('next_attempt_at', '<=', now());
                })
                ->min('created_at');

            $dead = Outbox::query()->where('state', 'dead')->count();
        } catch (Throwable $e) {
            return $this->failed('outbox', false, $e, $startedAt);
        }

        $waited = $oldest === null
            ? 0
            : max(0, now()->getTimestamp() - Carbon::parse((string) $oldest)->getTimestamp());

        $ok = $waited <= self::OUTBOX_WAIT_LIMIT_SECONDS && $dead <= self::OUTBOX_DEAD_LIMIT;

        return $this->result(
            $ok,
            false,
            'oldest ready row waiting '.$waited.'s (limit '.self::OUTBOX_WAIT_LIMIT_SECONDS.'s), '
                .$dead.' dead (limit '.self::OUTBOX_DEAD_LIMIT.')',
            $startedAt,
        );
    }

    /**
     * Round-trips a small object through the default disk: catches a full disk,
     * missing bucket, wrong credentials or an unwritable volume.
     *
     * @return array{ok: bool, critical: bool, detail: string, ms: float}
     */
    private function checkStorage(): array
    {
        $startedAt = microtime(true);
        $disk = Storage::disk();
        $key = 'health/'.Str::uuid()->toString().'.txt';

        try {
            $disk->put($key, 'ok');
            $read = $disk->get($key);
            $disk->delete($key);

            if ($read !== 'ok') {
                return $this->result(false, true, 'round-trip mismatch', $startedAt);
            }

            return $this->result(true, true, (string) config('filesystems.default'), $startedAt);
        } catch (Throwable $e) {
            return $this->failed('storage', true, $e, $startedAt);
        }
    }

    /**
     * Reachability only; no token is sent and no course data is read.
     *
     * @return array{ok: bool, critical: bool, detail: string, ms: float}
     */
    private function checkMoodle(): array
    {
        $startedAt = microtime(true);
        $baseUrl = (string) config('moodle.base_url', '');

        if (trim($baseUrl) === '') {
            return $this->result(true, false, 'not configured', $startedAt);
        }

        try {
            $response = Http::timeout((int) config('moodle.health_timeout', 3))
                ->connectTimeout((int) config('moodle.health_timeout', 3))
                ->get($baseUrl);

            $ok = $response->status() < 500;

            return $this->result(
                $ok,
                false,
                'HTTP '.$response->status(),
                $startedAt,
            );
        } catch (Throwable $e) {
            return $this->failed('moodle', false, $e, $startedAt);
        }
    }

    /** @return array{ok: bool, critical: bool, detail: string, ms: float} */
    private function result(bool $ok, bool $critical, string $detail, float $startedAt): array
    {
        return [
            'ok' => $ok,
            'critical' => $critical,
            'detail' => $detail,
            'ms' => round((microtime(true) - $startedAt) * 1000, 1),
        ];
    }

    /**
     * @return array{ok: bool, critical: bool, detail: string, ms: float}
     */
    private function failed(string $name, bool $critical, Throwable $e, float $startedAt): array
    {
        Log::warning('health.check_failed', [
            'check' => $name,
            'error' => $e->getMessage(),
        ]);

        return $this->result(false, $critical, $e::class.': '.Str::limit($e->getMessage(), 160), $startedAt);
    }
}
