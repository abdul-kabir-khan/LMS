<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\Outbox;
use App\Modules\Platform\Support\SchedulerHeartbeat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Throwable;

final class HealthTest extends TestCase
{
    // The outbox check reads the table, so the probe now needs a schema.
    use RefreshDatabase;

    public function test_it_reports_every_dependency(): void
    {
        $this->getJson('/health')
            ->assertOk()
            ->assertJsonStructure([
                'status',
                'environment',
                'timestamp',
                'duration_ms',
                'checks' => [
                    'database' => ['ok', 'critical', 'detail', 'ms'],
                    'redis' => ['ok', 'critical', 'detail', 'ms'],
                    'storage' => ['ok', 'critical', 'detail', 'ms'],
                    'queue' => ['ok', 'critical', 'detail', 'ms'],
                    'scheduler' => ['ok', 'critical', 'detail', 'ms'],
                    'outbox' => ['ok', 'critical', 'detail', 'ms'],
                    'moodle' => ['ok', 'critical', 'detail', 'ms'],
                ],
            ])
            ->assertJsonPath('checks.database.ok', true)
            ->assertJsonPath('checks.storage.ok', true)
            ->assertJsonPath('checks.outbox.ok', true);
    }

    public function test_an_empty_outbox_is_healthy(): void
    {
        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.outbox.ok', true)
            ->assertJsonPath('checks.outbox.critical', false);
    }

    public function test_a_dead_row_degrades_health(): void
    {
        // A dead row is work that stopped and needs a person; the screen
        // existing is not the same as anyone watching it.
        $this->outboxRow(['state' => 'dead', 'retry_count' => Outbox::MAX_ATTEMPTS, 'dead_at' => now()]);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.outbox.ok', false);

        $this->assertStringContainsString('1 dead', (string) $this->getJson('/health')->json('checks.outbox.detail'));
    }

    public function test_an_old_ready_row_degrades_health(): void
    {
        $this->freezeTime();

        $row = $this->outboxRow();
        $row->forceFill(['created_at' => now()->subMinutes(10)])->save();

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.outbox.ok', false)
            ->assertJsonPath('checks.outbox.detail', 'oldest ready row waiting 600s (limit 300s), 0 dead (limit 0)');
    }

    public function test_a_row_waiting_out_its_backoff_is_not_a_stall(): void
    {
        $this->freezeTime();

        $row = $this->outboxRow(['state' => 'retrying', 'retry_count' => 1]);
        $row->forceFill([
            'created_at' => now()->subHour(),
            'next_attempt_at' => now()->addMinutes(5),
        ])->save();

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.outbox.ok', true);
    }

    /** @param array<string, mixed> $attributes */
    private function outboxRow(array $attributes = []): Outbox
    {
        return Outbox::create(array_merge([
            'entity_type' => 'course_mapping',
            'entity_id' => 1,
            'action' => 'sync_push',
            'state' => 'pending',
            'retry_count' => 0,
            'idempotency_key' => 'health:'.uniqid('', true),
        ], $attributes));
    }

    public function test_it_is_not_cacheable(): void
    {
        $response = $this->getJson('/health');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('noindex', $response->headers->get('X-Robots-Tag'));
    }

    public function test_redis_is_skipped_when_no_driver_uses_it(): void
    {
        config([
            'cache.default' => 'array',
            'session.driver' => 'array',
            'queue.default' => 'sync',
        ]);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('checks.redis.ok', true)
            ->assertJsonPath('checks.redis.detail', 'not configured for this environment');
    }

    public function test_a_successful_redis_ping_reports_ok(): void
    {
        $this->useRedisDrivers();
        $this->fakeRedis(ping: 'PONG');

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.redis.ok', true)
            ->assertJsonPath('checks.redis.critical', true)
            ->assertJsonPath('checks.redis.detail', 'PONG');
    }

    public function test_a_failed_redis_ping_is_critical_and_returns_503(): void
    {
        $this->useRedisDrivers();
        $this->fakeRedis(exception: new \RuntimeException('Connection refused'));

        $this->getJson('/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'unavailable')
            ->assertJsonPath('checks.redis.ok', false)
            ->assertJsonPath('checks.redis.critical', true)
            ->assertJsonPath('checks.database.ok', true);

        $this->assertStringContainsString('Connection refused', (string) $this->getJson('/health')->json('checks.redis.detail'));
    }

    public function test_a_queue_driver_other_than_redis_is_not_inspected(): void
    {
        config(['queue.default' => 'database']);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('checks.queue.ok', true)
            ->assertJsonPath('checks.queue.critical', false)
            ->assertJsonPath('checks.queue.detail', "driver 'database' is not inspected");
    }

    public function test_an_empty_redis_queue_is_healthy(): void
    {
        $this->useRedisDrivers();
        $this->fakeRedis(ping: 'PONG');

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.queue.ok', true)
            ->assertJsonPath('checks.queue.detail', 'empty');
    }

    public function test_a_job_waiting_under_the_limit_is_still_healthy(): void
    {
        $this->freezeTime();
        $this->useRedisDrivers();
        $this->fakeRedis(ping: 'PONG', queuePayload: $this->payloadAged(30));

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.queue.ok', true)
            ->assertJsonPath('checks.queue.critical', false)
            ->assertJsonPath('checks.queue.detail', 'oldest job waiting 30s (limit 60s)');
    }

    public function test_a_job_waiting_over_a_minute_degrades_health(): void
    {
        $this->freezeTime();
        $this->useRedisDrivers();
        $this->fakeRedis(ping: 'PONG', queuePayload: $this->payloadAged(90));

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.queue.ok', false)
            ->assertJsonPath('checks.queue.critical', false)
            ->assertJsonPath('checks.queue.detail', 'oldest job waiting 90s (limit 60s)');
    }

    public function test_a_payload_without_a_readable_age_is_not_reported_as_a_stall(): void
    {
        $this->useRedisDrivers();
        $this->fakeRedis(ping: 'PONG', queuePayload: 'not-json');

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.queue.ok', true)
            ->assertJsonPath('checks.queue.detail', 'oldest job has no readable age');
    }

    public function test_a_scheduler_that_has_never_run_is_not_called_stale(): void
    {
        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.scheduler.ok', true)
            ->assertJsonPath('checks.scheduler.critical', false)
            ->assertJsonPath('checks.scheduler.detail', 'no readable heartbeat');
    }

    public function test_a_recent_scheduler_heartbeat_is_healthy(): void
    {
        $this->freezeTime();
        $this->heartbeatAged(40);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.scheduler.ok', true)
            ->assertJsonPath('checks.scheduler.detail', 'last run 40s ago (limit 180s)');
    }

    public function test_a_stale_scheduler_heartbeat_degrades_health_without_failing_the_probe(): void
    {
        $this->freezeTime();
        $this->heartbeatAged(600);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.scheduler.ok', false)
            ->assertJsonPath('checks.scheduler.critical', false)
            ->assertJsonPath('checks.scheduler.detail', 'last run 600s ago (limit 180s)');
    }

    public function test_an_unreadable_heartbeat_is_not_reported_as_a_stall(): void
    {
        Cache::forever(SchedulerHeartbeat::CACHE_KEY, 'yesterday');

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.scheduler.ok', true)
            ->assertJsonPath('checks.scheduler.detail', 'no readable heartbeat');
    }

    public function test_the_scheduler_writes_a_heartbeat_when_it_ticks(): void
    {
        $this->freezeTime();

        $this->assertNull(SchedulerHeartbeat::lastRunAt());

        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertSame(now()->getTimestamp(), SchedulerHeartbeat::lastRunAt());
    }

    public function test_a_moodle_outage_degrades_status_but_keeps_the_app_available(): void
    {
        config(['moodle.base_url' => 'https://lms.test']);
        Http::fake(['*' => Http::response('down', 503)]);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('checks.moodle.ok', false)
            ->assertJsonPath('checks.moodle.critical', false);
    }

    public function test_a_reachable_moodle_reports_ok(): void
    {
        config(['moodle.base_url' => 'https://lms.test']);
        Http::fake(['*' => Http::response('', 200)]);

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.moodle.ok', true);
    }

    public function test_moodle_is_reported_as_not_configured_by_default(): void
    {
        config(['moodle.base_url' => null]);
        Http::fake();

        $this->getJson('/health')
            ->assertOk()
            ->assertJsonPath('checks.moodle.detail', 'not configured');

        Http::assertNothingSent();
    }

    /**
     * Redis is only probed when a configured driver actually depends on it.
     *
     * The queue driver is used rather than cache/session: dispatching is the only
     * consumer that does not eagerly build a store during the request, so the
     * faked manager below is not type-checked by `RedisStore`'s constructor.
     */
    private function useRedisDrivers(): void
    {
        config([
            'cache.default' => 'array',
            'session.driver' => 'array',
            'queue.default' => 'redis',
        ]);
    }

    /**
     * Swap the `redis` manager binding for a stand-in so no server is needed.
     * `Redis::connection()->ping()` is all the health check calls.
     */
    private function fakeRedis(
        string $ping = 'PONG',
        ?Throwable $exception = null,
        string|false $queuePayload = false,
    ): void {
        $this->app->instance('redis', new class($ping, $exception, $queuePayload)
        {
            public function __construct(
                private readonly string $ping,
                private readonly ?Throwable $exception,
                private readonly string|false $queuePayload,
            ) {}

            public function connection(): object
            {
                return new class($this->ping, $this->exception, $this->queuePayload)
                {
                    public function __construct(
                        private readonly string $ping,
                        private readonly ?Throwable $exception,
                        private readonly string|false $queuePayload,
                    ) {}

                    public function ping(): string
                    {
                        if ($this->exception instanceof Throwable) {
                            throw $this->exception;
                        }

                        return $this->ping;
                    }

                    public function lindex(string $key, int $index): string|false
                    {
                        if ($this->exception instanceof Throwable) {
                            throw $this->exception;
                        }

                        return $index === 0 ? $this->queuePayload : false;
                    }
                };
            }
        });
    }

    /**
     * Seeds the shape `SchedulerHeartbeat::record()` writes, backdated: these
     * tests exercise the reader, and `record()` has no seam for the clock.
     */
    private function heartbeatAged(int $seconds): void
    {
        // Matches what the shared Redis store hands back in production: a numeric
        // string, not the integer written. The array store in tests would not
        // catch a reader that only understood integers.
        Cache::forever(SchedulerHeartbeat::CACHE_KEY, (string) (now()->getTimestamp() - $seconds));
    }

    /** The one field the queue check reads, in Laravel's `createdAt` shape. */
    private function payloadAged(int $seconds): string
    {
        return (string) json_encode(['createdAt' => now()->getTimestamp() - $seconds]);
    }
}
