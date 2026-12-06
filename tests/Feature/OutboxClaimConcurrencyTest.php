<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Platform\Models\Outbox;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Proves the claim is one transaction with `FOR UPDATE SKIP LOCKED`, which is
 * what stops two workers processing the same row (ADR-008).
 *
 * SQLite compiles FOR UPDATE away, so this skips itself there; the CI
 * integration job runs it against Postgres.
 *
 * The second worker is a real second PDO connection with a short lock timeout:
 *
 * - with SKIP LOCKED it takes the next row and returns;
 * - with a plain FOR UPDATE it waits on the first worker and Postgres answers
 *   55P03, so the test fails instead of hanging.
 *
 * DatabaseMigrations (not RefreshDatabase) is required: RefreshDatabase wraps
 * the test in a transaction, and the second connection could not see the
 * fixtures at all.
 */
final class OutboxClaimConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row-level locks and SKIP LOCKED are only observable against Postgres.');
        }

        // A second, independent PDO connection: this is the rival worker.
        config()->set('database.connections.pgsql_probe', config('database.connections.pgsql'));
        DB::connection('pgsql_probe')->statement("SET lock_timeout = '750ms'");
    }

    public function test_a_second_worker_takes_the_next_row_instead_of_waiting(): void
    {
        $held = $this->row('held');
        $next = $this->row('next');

        $first = DB::connection();
        $first->beginTransaction();

        try {
            $claimedByFirst = Outbox::claimNext();

            $this->assertSame($held->id, $claimedByFirst?->id);

            // A plain FOR UPDATE blocks on the first claim and raises 55P03 here.
            $claimedBySecond = Outbox::claimNext('pgsql_probe');

            $this->assertNotNull(
                $claimedBySecond,
                'The second worker got no row: the claim waited on (or skipped past) the row another worker held.',
            );
            $this->assertSame($next->id, $claimedBySecond->id);
            $this->assertSame('processing', $claimedBySecond->state);
        } finally {
            $first->rollBack();
        }
    }

    public function test_two_claims_never_return_the_same_row(): void
    {
        $firstRow = $this->row('first');
        $secondRow = $this->row('second');

        $first = Outbox::claimNext();
        $second = Outbox::claimNext('pgsql_probe');

        $this->assertSame($firstRow->id, $first?->id);

        // The old claim marked nothing and locked nothing beyond its statement,
        // so both workers read this row and processed it twice.
        $this->assertSame($secondRow->id, $second?->id, 'Two workers claimed the same outbox row.');
        $this->assertSame('processing', $first?->fresh()->state, 'The claim must commit the processing state, not leave the row pending for the next worker.');
    }

    public function test_a_row_at_the_attempt_limit_is_retired_not_claimed(): void
    {
        $stranded = $this->row('stranded', ['retry_count' => Outbox::MAX_ATTEMPTS]);

        $this->assertNull(Outbox::claimNext());

        $stranded->refresh();

        $this->assertSame('dead', $stranded->state);
        $this->assertNotNull($stranded->dead_at);
    }

    /** @param array<string, mixed> $attributes */
    private function row(string $action, array $attributes = []): Outbox
    {
        return Outbox::create(array_merge([
            'entity_type' => 'course_mapping',
            'entity_id' => 1,
            'action' => $action,
            'state' => 'pending',
            'retry_count' => 0,
            'idempotency_key' => 'test:'.Str::uuid(),
        ], $attributes));
    }
}
