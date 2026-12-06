<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Platform\Models\Outbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The outbox state machine (ADR-008) and the worker that drives it.
 *
 * The defects these pin: the drain was never scheduled, so every row sat
 * `pending` and the Integration Issues screen managed a queue nothing ran; a
 * failed row was written `failed`, which no claim ever read again; the worker
 * marked dead at one threshold while the claim stopped at another, so a row
 * could sit at the limit claimed by nobody and shown to nobody; and the manual
 * retry reset the counter, giving a poison row six fresh attempts per click.
 */
final class OutboxStateMachineTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_scheduler_dispatches_the_drain(): void
    {
        Queue::fake();

        $this->artisan('schedule:run')->assertSuccessful();

        Queue::assertPushed(ProcessOutboxJob::class);
    }

    public function test_a_run_drains_every_claimable_row(): void
    {
        // course_mapping, user_mapping and sync_progress previously had handlers
        // that only logged and returned, so the drain marked them `succeeded` even
        // though nothing was delivered. Now their handlers throw, so the row goes
        // through recordFailure() and stays `retrying` with one attempt spent.
        $rows = collect(['course_mapping', 'user_mapping', 'sync_progress'])
            ->map(fn (string $type): Outbox => $this->row(['entity_type' => $type]));

        (new ProcessOutboxJob)->handle();

        foreach ($rows as $row) {
            $row->refresh();

            $this->assertSame('retrying', $row->state,
                "{$row->entity_type} should be retrying, not succeeded, since its handler throws.");
            $this->assertSame(1, $row->retry_count,
                "{$row->entity_type} must be attempted once in the run, no more.");
        }
    }

    public function test_a_run_spends_at_most_one_attempt_per_row(): void
    {
        // The drain used to reclaim its own failed row: `retrying` is claimable,
        // so the row was the oldest claimable row again a moment later and one run
        // spent all six attempts inside a second. A brief Moodle hiccup would then
        // have killed the row permanently, with no tick to recover on.
        $row = $this->row();

        (new ProcessOutboxJob)->handle();

        $row->refresh();

        $this->assertSame(1, $row->retry_count,
            'One run must spend exactly one attempt on a row, however many rows there are.');
        $this->assertSame('retrying', $row->state,
            'The rest of the budget belongs to later ticks.');
        $this->assertNull($row->dead_at);

        // The next tick spends the next attempt: retries are spread out, not
        // skipped. It must also wait out the row's own backoff step first.
        $this->travel(2)->minutes();

        (new ProcessOutboxJob)->handle();

        $row->refresh();

        $this->assertSame(2, $row->retry_count,
            'Each tick must spend one more attempt on the row that failed.');
    }

    public function test_a_row_that_failed_once_is_claimed_again(): void
    {
        // Its handler throws, so no drain can end this row `succeeded`; what the
        // claim has to prove is that a `retrying` row is handed to a worker at
        // all. Reading only `pending` made every single failure permanent.
        $row = $this->row(['state' => 'retrying', 'retry_count' => 1]);

        $this->assertSame(
            $row->id,
            Outbox::claimNext()?->id,
            'A retrying row must be claimable, or every failure is permanent.',
        );
    }

    public function test_a_run_with_nothing_to_do_leaves_the_table_alone(): void
    {
        $dead = $this->row(['state' => 'dead', 'retry_count' => Outbox::MAX_ATTEMPTS, 'dead_at' => now()]);

        (new ProcessOutboxJob)->handle();

        $this->assertSame('dead', $dead->fresh()?->state);
    }

    public function test_a_failed_attempt_retries_until_the_attempts_are_spent(): void
    {
        $row = $this->row();

        $row->recordFailure();
        $row->refresh();

        $this->assertSame('retrying', $row->state);
        $this->assertSame(1, $row->retry_count);
        $this->assertNotNull($row->failed_at);
        $this->assertNull($row->dead_at);

        $row->forceFill(['retry_count' => Outbox::MAX_ATTEMPTS - 1])->save();
        $row->recordFailure();
        $row->refresh();

        $this->assertSame('dead', $row->state, 'The last attempt must put the row on the Integration Issues screen.');
        $this->assertSame(Outbox::MAX_ATTEMPTS, $row->retry_count);
        $this->assertNotNull($row->dead_at);
    }

    public function test_a_row_with_no_handler_is_not_marked_succeeded(): void
    {
        // These three types previously had handlers that only logged and returned,
        // causing the row to be marked `succeeded` even though nothing was delivered.
        // Now their handlers throw, so the row goes through recordFailure() → dead.
        //
        // `enrollment_push` and `enrollment_revocation` are not listed here: they
        // are the types LearningService writes and they now have handlers that
        // call Moodle (tests/Feature/OutboxEnrollmentHandlersTest).
        $courseMap = $this->row(['entity_type' => 'course_mapping', 'action' => 'sync_push']);
        $userMap = $this->row(['entity_type' => 'user_mapping', 'action' => 'create']);
        $syncProg = $this->row(['entity_type' => 'sync_progress', 'action' => 'record']);

        $rows = [$courseMap, $userMap, $syncProg];

        (new ProcessOutboxJob)->handle();

        foreach ($rows as $row) {
            $row->refresh();

            $this->assertNotSame(
                'succeeded',
                $row->state,
                "[{$row->entity_type}] was marked succeeded although nothing delivered it.",
            );
            $this->assertSame(
                'retrying',
                $row->state,
                'The first run spends one attempt and leaves the row for the next tick.',
            );
            $this->assertSame(1, $row->retry_count);
        }

        // One attempt per run, so the budget is spent one tick at a time, each
        // step after the row's own retry delay has elapsed.
        for ($run = 1; $run < Outbox::MAX_ATTEMPTS; $run++) {
            $this->travel(2)->days();
            (new ProcessOutboxJob)->handle();
        }

        foreach ($rows as $row) {
            $row->refresh();

            $this->assertSame(
                'dead',
                $row->state,
                'A row no handler can deliver must end up on the Integration Issues screen.',
            );
            $this->assertSame(
                Outbox::MAX_ATTEMPTS, $row->retry_count,
                'The row must have exhausted its attempts.',
            );
            $this->assertNotNull($row->dead_at);
        }
    }

    public function test_a_row_stuck_processing_is_reclaimed(): void
    {
        $abandoned = $this->row([
            'state' => 'processing',
            'claim_at' => now()->subMinutes(Outbox::STALE_CLAIM_MINUTES + 1),
        ]);

        $claimed = Outbox::claimNext();

        $this->assertSame(
            $abandoned->id,
            $claimed?->id,
            'A row its worker never finished must be handed to another worker, not stranded as processing.',
        );

        $abandoned->refresh();

        $this->assertSame('processing', $abandoned->state);
        $this->assertSame(
            1,
            $abandoned->retry_count,
            'The abandoned attempt must count, or a row that kills its worker would loop forever.',
        );
        $this->assertTrue($abandoned->claim_at?->greaterThan(now()->subMinute()) ?? false);
    }

    public function test_a_claim_a_worker_is_still_holding_is_left_alone(): void
    {
        $running = $this->row(['state' => 'processing', 'claim_at' => now()->subMinute()]);

        $this->assertNull(Outbox::claimNext());

        $running->refresh();

        $this->assertSame('processing', $running->state, 'A live claim must not be reclaimed while its external call is still running.');
        $this->assertSame(0, $running->retry_count);
    }

    public function test_an_abandoned_row_with_no_attempts_left_is_retired(): void
    {
        $abandoned = $this->row([
            'state' => 'processing',
            'claim_at' => now()->subMinutes(Outbox::STALE_CLAIM_MINUTES + 1),
            'retry_count' => Outbox::MAX_ATTEMPTS - 1,
        ]);

        $this->assertNull(Outbox::claimNext());

        $abandoned->refresh();

        $this->assertSame('dead', $abandoned->state);
        $this->assertNotNull($abandoned->dead_at);
    }

    public function test_an_exhausted_row_is_retired_instead_of_stranded(): void
    {
        $stranded = $this->row(['retry_count' => Outbox::MAX_ATTEMPTS]);

        $this->assertNull(Outbox::claimNext(), 'A row at the attempt limit must not be claimed again.');

        $stranded->refresh();

        $this->assertSame('dead', $stranded->state, 'A row at the attempt limit must become visible to staff, not sit pending forever.');
        $this->assertNotNull($stranded->dead_at);
    }

    /** @param array<string, mixed> $attributes */
    private function row(array $attributes = []): Outbox
    {
        return Outbox::create(array_merge([
            'entity_type' => 'course_mapping',
            'entity_id' => 1,
            'action' => 'sync_push',
            'state' => 'pending',
            'retry_count' => 0,
            'idempotency_key' => 'test:'.Str::uuid(),
        ], $attributes));
    }
}
