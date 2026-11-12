<?php

declare(strict_types=1);

namespace App\Modules\Platform\Http\Controllers;

use Illuminate\Http\JsonResponse;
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
 * Moodle failure degrades the status but still returns 200.
 */
final class HealthController
{
    public function __invoke(): JsonResponse
    {
        $startedAt = microtime(true);

        $checks = [
            'database' => $this->checkDatabase(),
            'redis' => $this->checkRedis(),
            'storage' => $this->checkStorage(),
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
