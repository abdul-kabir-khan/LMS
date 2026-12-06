<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The upgrade path for data that already exists.
 *
 * `idempotency_key` was nullable and unindexed, so a producer that ran twice
 * could have written the same key more than once — and the hardening migration's
 * unique index would abort the upgrade on exactly the database that needs it.
 * That branch never runs on a freshly migrated table, so a normal test cannot
 * reach it: this one reverts to the pre-hardening schema with the migration's own
 * `down()`, fills it with the duplicates live data could hold, and replays
 * `up()`.
 *
 * Postgres only: it is the database the app ships on, the one that enforces the
 * constraint being added, and the one whose failure mode (an aborted DDL
 * migration) this path exists to prevent.
 */
final class OutboxMigrationDedupeTest extends TestCase
{
    use RefreshDatabase;

    /** The file returns an anonymous class, so it is loaded once for the class. */
    private static ?Migration $migration = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('The pre-hardening replay is proven against Postgres, the production database.');
        }
    }

    public function test_the_migration_deduplicates_existing_keys_without_losing_a_row(): void
    {
        $migration = $this->hardeningMigration();

        // Back to the schema the migration will meet in production.
        $migration->down();

        $succeeded = $this->legacyRow('succeeded', 'enrollment_push:1:31');
        $pending = $this->legacyRow('pending', 'enrollment_push:1:31');
        $deadOriginal = $this->legacyRow('dead', 'enrollment_revocation:5');
        $deadDuplicate = $this->legacyRow('dead', 'enrollment_revocation:5');
        $nullKey = $this->legacyRow('pending', null);
        $failed = $this->legacyRow('failed', 'course_mapping:10');

        $migration->up();

        $this->assertSame(6, DB::table('outbox')->count(), 'Deduplicating must not delete rows.');

        $this->assertSame(0, $this->duplicateKeyGroups(), 'The unique index would not have survived duplicates.');
        $this->assertSame(0, DB::table('outbox')->whereNull('idempotency_key')->count());

        // The row that still has work to do keeps the key; the one that already
        // succeeded is the duplicate, so a queued delivery is never the row that
        // loses its identity to a finished one.
        $this->assertSame('enrollment_push:1:31', $this->keyOf($pending));
        $this->assertSame('duplicate:'.$succeeded->id, $this->keyOf($succeeded));
        $this->assertStringContainsString('enrollment_push:1:31', (string) $this->lastErrorOf($succeeded));
        $this->assertStringContainsString('#'.$pending->id, (string) $this->lastErrorOf($succeeded));

        // Two dead rows have no work to prefer, so the original keeps the key.
        $this->assertSame('enrollment_revocation:5', $this->keyOf($deadOriginal));
        $this->assertSame('duplicate:'.$deadDuplicate->id, $this->keyOf($deadDuplicate));

        $this->assertSame('legacy:'.$nullKey->id, $this->keyOf($nullKey), 'A null key must be backfilled, not reused.');
        $this->assertSame('retrying', $this->stateOf($failed), 'A legacy `failed` row must become claimable again.');
    }

    public function test_the_migrated_column_refuses_a_duplicate_or_missing_key(): void
    {
        $row = $this->insertPostHardeningRow('enrollment_push:1:31');

        DB::table('outbox')->insert($row);

        $this->assertStatementRefused(
            fn () => DB::table('outbox')->insert($row),
            'The unique index must reject a second row with the same key.',
        );

        $withoutKey = array_merge($row, ['idempotency_key' => null]);

        $this->assertStatementRefused(
            fn () => DB::table('outbox')->insert($withoutKey),
            'The column must refuse a row with no key at all.',
        );
    }

    /**
     * Run one statement that must fail without poisoning the test's transaction.
     *
     * A failed statement aborts a Postgres transaction, so each attempt runs
     * inside its own savepoint (a nested `DB::transaction`).
     */
    private function assertStatementRefused(callable $statement, string $message): void
    {
        $refused = false;

        try {
            DB::transaction($statement);
        } catch (QueryException) {
            $refused = true;
        }

        $this->assertTrue($refused, $message);
    }

    private function hardeningMigration(): Migration
    {
        if (self::$migration === null) {
            $migration = require database_path('migrations/2026_12_10_000001_harden_outbox_table.php');

            self::$migration = $migration;
        }

        return self::$migration;
    }

    /**
     * A row as the pre-hardening schema held it: no priority, no
     * `next_attempt_at`, no `last_error`, and a nullable key.
     *
     * @return object{id: int}
     */
    private function legacyRow(string $state, ?string $key): object
    {
        $id = DB::table('outbox')->insertGetId([
            'entity_type' => 'enrollment_push',
            'entity_id' => 1,
            'action' => 'push',
            'payload' => json_encode(['enrollment_id' => 1]),
            'state' => $state,
            'idempotency_key' => $key,
            'retry_count' => $state === 'dead' ? 7 : 0,
            'dead_at' => $state === 'dead' ? Carbon::now() : null,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        return (object) ['id' => $id];
    }

    /** @return array<string, mixed> */
    private function insertPostHardeningRow(string $key): array
    {
        return [
            'entity_type' => 'enrollment_push',
            'entity_id' => 2,
            'action' => 'push',
            'state' => 'pending',
            'idempotency_key' => $key,
            'retry_count' => 0,
            'priority' => 0,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ];
    }

    private function duplicateKeyGroups(): int
    {
        return DB::table('outbox')
            ->select('idempotency_key')
            ->groupBy('idempotency_key')
            ->havingRaw('count(*) > 1')
            ->get()
            ->count();
    }

    private function keyOf(object $row): ?string
    {
        /** @var string|null $key */
        $key = DB::table('outbox')->where('id', $row->id)->value('idempotency_key');

        return $key;
    }

    private function stateOf(object $row): ?string
    {
        /** @var string|null $state */
        $state = DB::table('outbox')->where('id', $row->id)->value('state');

        return $state;
    }

    private function lastErrorOf(object $row): ?string
    {
        /** @var string|null $error */
        $error = DB::table('outbox')->where('id', $row->id)->value('last_error');

        return $error;
    }
}
