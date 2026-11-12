<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Throwable;

final class HealthTest extends TestCase
{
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
                    'moodle' => ['ok', 'critical', 'detail', 'ms'],
                ],
            ])
            ->assertJsonPath('checks.database.ok', true)
            ->assertJsonPath('checks.storage.ok', true);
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
    private function fakeRedis(string $ping = 'PONG', ?Throwable $exception = null): void
    {
        $this->app->instance('redis', new class($ping, $exception)
        {
            public function __construct(
                private readonly string $ping,
                private readonly ?Throwable $exception,
            ) {}

            public function connection(): object
            {
                return new class($this->ping, $this->exception)
                {
                    public function __construct(
                        private readonly string $ping,
                        private readonly ?Throwable $exception,
                    ) {}

                    public function ping(): string
                    {
                        if ($this->exception instanceof Throwable) {
                            throw $this->exception;
                        }

                        return $this->ping;
                    }
                };
            }
        });
    }
}
