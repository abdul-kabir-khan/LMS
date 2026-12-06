<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Students\Models\Student;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The retry horizon, the idempotency guarantee and retention.
 *
 * All three were promises without a mechanism: the ADR described a ladder of
 * 1 m → 24 h while the code spent six attempts in six minutes, `idempotency_key`
 * was nullable and non-unique so a replay was a second delivery, and nothing
 * ever pruned the table.
 */
final class OutboxRetryPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_attempt_budget_matches_the_retry_ladder(): void
    {
        $this->assertSame(
            count(Outbox::RETRY_DELAYS_MINUTES) + 1,
            Outbox::MAX_ATTEMPTS,
            'A row gets one attempt per ladder step plus the final one; two constants disagreeing is how rows get stranded.',
        );
    }

    public function test_the_ladder_reaches_a_full_day(): void
    {
        $last = Outbox::RETRY_DELAYS_MINUTES[count(Outbox::RETRY_DELAYS_MINUTES) - 1];

        $this->assertSame(1440, $last, 'The final wait must be a day, or a long outage is still permanent failure.');
    }

    public function test_the_ladder_never_shortens(): void
    {
        $previous = 0;

        foreach (Outbox::RETRY_DELAYS_MINUTES as $delay) {
            $this->assertGreaterThan($previous, $delay, 'A backoff ladder must grow, not oscillate.');
            $previous = $delay;
        }
    }

    public function test_a_failed_row_waits_out_its_backoff_before_it_is_claimed_again(): void
    {
        $row = $this->row('course_mapping');

        (new ProcessOutboxJob)->handle();

        $row->refresh();

        $this->assertSame('retrying', $row->state);
        $this->assertNotNull($row->next_attempt_at);
        $this->assertSame(1, $row->retry_count);

        $this->assertNull(
            Outbox::claimNext(),
            'A row waiting out its delay is not ready; claiming it would spend an attempt early.',
        );

        $this->travel(61)->seconds();

        $this->assertSame($row->id, Outbox::claimNext()?->id);
    }

    public function test_each_failure_uses_the_next_step_of_the_ladder(): void
    {
        $row = $this->row('course_mapping');

        foreach (Outbox::RETRY_DELAYS_MINUTES as $index => $delay) {
            $before = now();

            $row->refresh();
            $row->recordFailure('attempt '.($index + 1).' failed');

            $row->refresh();

            $this->assertSame($index + 1, $row->retry_count);
            $this->assertSame('retrying', $row->state);
            $this->assertNotNull($row->next_attempt_at);
            $this->assertSame(
                $delay,
                (int) round($before->diffInMinutes($row->next_attempt_at)),
                "Attempt {$row->retry_count} must wait {$delay} minutes.",
            );

            $this->travel($delay + 1)->minutes();
        }

        $row->recordFailure('the last attempt failed');
        $row->refresh();

        $this->assertSame('dead', $row->state, 'Once the ladder is spent the row needs a person.');
        $this->assertNull($row->next_attempt_at);
        $this->assertNotNull($row->dead_at);
    }

    public function test_a_failed_attempt_records_why_on_the_row(): void
    {
        $row = $this->row('course_mapping');

        $row->recordFailure('Moodle answered invalidcourseid');

        $row->refresh();

        $this->assertSame('Moodle answered invalidcourseid', $row->last_error);
    }

    public function test_a_stale_claim_is_retried_immediately_and_says_so(): void
    {
        $row = $this->row('course_mapping', [
            'state' => 'processing',
            'claim_at' => now()->subMinutes(Outbox::STALE_CLAIM_MINUTES + 1),
        ]);

        $this->assertNotNull(Outbox::claimNext());

        $row->refresh();

        $this->assertSame(1, $row->retry_count);
        $this->assertSame(
            'processing',
            $row->state,
            'The reclaimed row is claimed by the same sweep, so it is already running again.',
        );
        $this->assertStringContainsString('never recorded an outcome', (string) $row->last_error);
    }

    public function test_a_queued_row_is_recorded_once_per_idempotency_key(): void
    {
        $enrollment = $this->enrollment();
        $service = new LearningService;

        $this->assertTrue($service->pushEnrollmentToMoodle($enrollment->id, '31'));
        $this->assertTrue($service->pushEnrollmentToMoodle($enrollment->id, '31'));

        $this->assertSame(
            1,
            Outbox::query()->count(),
            'A repeat of the same operation must not queue a second Moodle call.',
        );
    }

    public function test_a_repeat_after_a_dead_row_queues_new_work(): void
    {
        $enrollment = $this->enrollment();
        $service = new LearningService;

        $service->pushEnrollmentToMoodle($enrollment->id, '31');

        $dead = Outbox::query()->sole();
        $dead->forceFill([
            'state' => 'dead',
            'retry_count' => Outbox::MAX_ATTEMPTS,
            'dead_at' => now(),
            'last_error' => 'Moodle was unreachable',
        ])->save();

        // The student is re-enrolled after the outage: the earlier occurrence
        // is over, so this is new work, not a duplicate.
        $this->assertTrue($service->pushEnrollmentToMoodle($enrollment->id, '31'));

        $this->assertSame(2, Outbox::query()->count());

        $dead->refresh();
        $queued = Outbox::query()->where('state', 'pending')->sole();

        $this->assertSame('superseded:'.$dead->id, $dead->idempotency_key);
        $this->assertSame('dead', $dead->state, 'The failed occurrence must stay on the screen as history.');
        $this->assertStringContainsString('Moodle was unreachable', (string) $dead->last_error, 'The original reason must survive.');
        $this->assertStringContainsString('Superseded by a new occurrence', (string) $dead->last_error);

        $this->assertSame('enrollment_push:'.$enrollment->id.':31', $queued->idempotency_key);
    }

    public function test_a_repeat_after_a_succeeded_row_queues_new_work(): void
    {
        $enrollment = $this->enrollment();
        $service = new LearningService;

        $service->revokeMoodleEnrollment($enrollment->id, '31');
        Outbox::query()->sole()->markSucceeded();

        // Withdrawn, re-instated, withdrawn again: the same enrolment and course
        // produce the same key, but the unenrolment has to happen a second time.
        $service->revokeMoodleEnrollment($enrollment->id, '31');

        $this->assertSame(2, Outbox::query()->count());
        $this->assertSame(
            1,
            Outbox::query()->where('state', 'pending')->count(),
            'A finished occurrence must not stand in for the new one.',
        );
    }

    public function test_the_database_refuses_a_duplicate_idempotency_key(): void
    {
        $this->expectException(UniqueConstraintViolationException::class);

        $this->row('course_mapping', ['idempotency_key' => 'fixed-key']);
        $this->row('course_mapping', ['idempotency_key' => 'fixed-key']);
    }

    public function test_an_enqueue_without_a_key_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Outbox::enqueue([
            'entity_type' => 'course_mapping',
            'entity_id' => 1,
            'action' => 'sync_push',
            'state' => 'pending',
            'retry_count' => 0,
        ]);
    }

    public function test_a_revocation_is_claimed_before_an_older_push(): void
    {
        $push = $this->row('enrollment_push', ['priority' => Outbox::PRIORITY_NORMAL]);

        // The push is old enough that FIFO alone would take it first, which is
        // what delayed a withdrawn student losing Moodle access behind a
        // backfill.
        $push->forceFill(['created_at' => now()->subHours(2)])->save();

        $revocation = $this->row('enrollment_revocation', ['priority' => Outbox::PRIORITY_URGENT]);

        $this->assertSame($revocation->id, Outbox::claimNext()?->id);
        $this->assertSame($push->id, Outbox::claimNext()?->id);
    }

    public function test_terminal_rows_are_pruned_after_retention_and_dead_ones_are_kept(): void
    {
        $old = now()->subDays(Outbox::PRUNE_AFTER_DAYS + 1);

        $succeeded = $this->row('course_mapping', ['state' => 'succeeded', 'created_at' => $old]);
        $dismissed = $this->row('course_mapping', ['state' => 'dismissed', 'created_at' => $old]);
        $dead = $this->row('course_mapping', ['state' => 'dead', 'retry_count' => Outbox::MAX_ATTEMPTS]);
        $fresh = $this->row('course_mapping', ['state' => 'succeeded']);

        $this->artisan('model:prune', ['--model' => [Outbox::class]])->assertSuccessful();

        $ids = Outbox::query()->pluck('id')->all();

        $this->assertNotContains($succeeded->id, $ids, 'A delivered row past retention must be pruned.');
        $this->assertNotContains($dismissed->id, $ids, 'A dismissed row past retention must be pruned.');
        $this->assertContains($dead->id, $ids, 'A dead row is an unhandled failure; it must never be pruned.');
        $this->assertContains($fresh->id, $ids, 'Retention is not immediate.');
    }

    public function test_the_legacy_failed_state_is_gone(): void
    {
        // The hardening migration moves existing `failed` rows to `retrying`;
        // keeping the state claimable "for old data" only hid the fact that no
        // code produced it any more.
        $this->assertNotContains('failed', Outbox::CLAIMABLE_STATES);
        $this->assertSame(0, DB::table('outbox')->where('state', 'failed')->count());
    }

    /** @param array<string, mixed> $attributes */
    private function row(string $entityType, array $attributes = []): Outbox
    {
        return Outbox::create(array_merge([
            'entity_type' => $entityType,
            'entity_id' => 1,
            'action' => 'sync_push',
            'state' => 'pending',
            'retry_count' => 0,
            'idempotency_key' => 'test:'.uniqid('', true),
        ], $attributes));
    }

    private function enrollment(): Enrollment
    {
        $branch = Branch::factory()->create();
        $batch = Batch::factory()->create(['branch_id' => $branch->id]);
        $student = Student::factory()->create(['branch_id' => $branch->id]);

        return Enrollment::factory()->create([
            'branch_id' => $branch->id,
            'batch_id' => $batch->id,
            'student_id' => $student->id,
        ]);
    }
}
