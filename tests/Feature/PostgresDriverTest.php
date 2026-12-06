<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Guards the Postgres configuration itself.
 *
 * `phpunit.xml` force-sets sqlite, so every "against Postgres" run has to come
 * from `phpunit.pgsql.xml`. If that stops taking effect, the Postgres run quietly
 * becomes a second sqlite run — which is how a numeric-string SUM() bug reached
 * the dev database with a green suite. This test turns that silent fallback into
 * a failure instead of a false pass.
 */
final class PostgresDriverTest extends TestCase
{
    public function test_the_postgres_configuration_really_runs_on_postgres(): void
    {
        if (! (bool) env('IMS_EXPECT_PGSQL', false)) {
            $this->markTestSkipped('Only phpunit.pgsql.xml asserts the driver.');
        }

        $connection = DB::connection();

        $this->assertSame('pgsql', $connection->getDriverName());
        $this->assertStringEndsWith('_test', (string) $connection->getDatabaseName(), 'The Postgres run must use a dedicated test database, never the dev one.');
    }
}
