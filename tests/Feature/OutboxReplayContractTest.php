<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Jobs\ProcessOutboxJob;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\Outbox;
use App\Modules\Students\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Delivery is at least once, and the reclaim path is what makes it so.
 *
 * A call that outlives the 15-minute claim lease is presumed dead and its row is
 * handed to another run, while the original call may still complete — so one
 * outbox row can reach Moodle twice. That was defensible only because the
 * handlers happen to be idempotent; the contract was implicit and untested
 * (ADR-008). This pins the replay and the fact that the two calls are identical,
 * which is what makes the second one an update rather than a duplicate.
 */
final class OutboxReplayContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'moodle.base_url' => 'https://moodle.test',
            'moodle.token' => 'test-token',
            'moodle.roles.student' => 5,
        ]);

        Http::fake(['moodle.test/*' => Http::response([], 200)]);
    }

    public function test_a_reclaimed_row_is_delivered_again_with_the_same_call(): void
    {
        $enrollment = $this->enrollment(4242);

        $row = Outbox::create([
            'entity_type' => 'enrollment_push',
            'entity_id' => $enrollment->id,
            'action' => 'push',
            'payload' => [
                'enrollment_id' => $enrollment->id,
                'moodle_course_id' => '31',
                'role' => 'student',
            ],
            'state' => 'pending',
            'retry_count' => 0,
            'idempotency_key' => 'enrollment_push:'.$enrollment->id.':31',
        ]);

        (new ProcessOutboxJob)->handle();

        $this->assertSame('succeeded', $row->fresh()?->state);
        Http::assertSentCount(1);

        // The worker died right after the call, before recording the outcome:
        // the row is left `processing` and its lease expires.
        $row->forceFill([
            'state' => 'processing',
            'claim_at' => now()->subMinutes(Outbox::STALE_CLAIM_MINUTES + 1),
            'retry_count' => 1,
        ])->save();

        (new ProcessOutboxJob)->handle();

        $this->assertSame('succeeded', $row->fresh()?->state);
        Http::assertSentCount(2);

        $sent = Http::recorded();

        $this->assertCount(2, $sent);

        [$first, $second] = [$sent[0][0], $sent[1][0]];

        $this->assertSame(
            $this->deliveryIdentity($first),
            $this->deliveryIdentity($second),
            'A replay must repeat the original call exactly; `enrol_manual_enrol_users` then updates the enrolment instead of creating a second one.',
        );
    }

    /**
     * The part of the request that decides what Moodle does, without the
     * transport-level keys.
     *
     * @return array<string, mixed>
     */
    private function deliveryIdentity(ClientRequest $request): array
    {
        return [
            'wsfunction' => $request['wsfunction'],
            'enrolments' => $request['enrolments'],
        ];
    }

    private function enrollment(int $moodleUserId): Enrollment
    {
        $branch = Branch::factory()->create();
        $batch = Batch::factory()->create(['branch_id' => $branch->id]);
        $student = Student::factory()->create(['branch_id' => $branch->id]);

        return Enrollment::factory()->create([
            'branch_id' => $branch->id,
            'batch_id' => $batch->id,
            'student_id' => $student->id,
            'lms_user_id' => $moodleUserId,
        ]);
    }
}
