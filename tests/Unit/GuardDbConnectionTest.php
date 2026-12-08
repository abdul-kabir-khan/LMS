<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Guard test that keeps the sqlite suite on its own database and cache.
 *
 * Laravel's Env repository reads $_SERVER before $_ENV, while the Compose `app`
 * container exports DB_CONNECTION=pgsql, DB_DATABASE=ims and CACHE_STORE=redis.
 * phpunit.xml therefore needs both the <env force="true"> and <server> entries;
 * this test mirrors that precedence so a leaked value fails here instead of
 * letting RefreshDatabase point `migrate:fresh` at the real database, or a
 * shared cache carry rate-limiter counters between tests.
 *
 * phpunit.pgsql.xml sets IMS_EXPECT_PGSQL, so this test skips there: that
 * configuration runs the same suite against Postgres on purpose.
 */
final class GuardDbConnectionTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function phpunitEnvironment(): array
    {
        return [
            'database connection' => ['DB_CONNECTION', 'sqlite'],
            'database name' => ['DB_DATABASE', ':memory:'],
            'cache store' => ['CACHE_STORE', 'array'],
        ];
    }

    #[DataProvider('phpunitEnvironment')]
    public function test_the_sqlite_suite_environment_wins(string $key, string $expected): void
    {
        $expectsPostgres = filter_var(
            $_SERVER['IMS_EXPECT_PGSQL'] ?? $_ENV['IMS_EXPECT_PGSQL'] ?? false,
            FILTER_VALIDATE_BOOL,
        );

        if ($expectsPostgres) {
            $this->markTestSkipped('phpunit.pgsql.xml runs the suite against Postgres by design.');
        }

        $actual = $_SERVER[$key] ?? $_ENV[$key] ?? '';

        self::assertSame(
            $expected,
            $actual,
            sprintf(
                '%s must resolve to "%s" when the test suite starts. If this fails, the '
                .'<env>/<server> entries for %s in phpunit.xml may have been removed, or a '
                .'host/Docker Compose environment variable overrode them.',
                $key,
                $expected,
                $key,
            ),
        );
    }
}
