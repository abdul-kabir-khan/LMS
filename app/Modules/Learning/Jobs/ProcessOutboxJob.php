<?php

declare(strict_types=1);

namespace App\Modules\Learning\Jobs;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Models\LrnUserMapping;
use App\Modules\Learning\Moodle\MoodleWebService;
use App\Modules\Platform\Models\Outbox;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Drains the outbox table, one row at a time, until nothing claimable is left
 * or the run's batch is used up.
 *
 * The scheduler dispatches it every minute (routes/console.php); the queue
 * worker executes it. Rows are claimed with `SELECT … FOR UPDATE SKIP LOCKED`
 * inside a transaction (Outbox::claimNext), so overlapping runs — or several
 * queue workers — each take a different row.
 *
 * Each row moves through `pending → processing → succeeded`, or a failure is
 * recorded by the model: `retrying` while attempts remain, `dead` when they are
 * spent. A `dead` row needs staff action on the Integration Issues screen.
 *
 * A row is attempted at most once per run. A failed row returns to `retrying`,
 * which is claimable, so a run that did not exclude what it already tried would
 * claim it again immediately and spend its whole budget in a second — turning a
 * one-second outage of the external system into a permanent failure. Excluding
 * them, together with the row's own `next_attempt_at` delay (Outbox's retry
 * ladder), spreads the attempts across ticks and hours.
 *
 * Only a handler that actually ran may mark a row `succeeded`. Entity types with
 * no delivery path have no arm at all and hit the default, which throws; the
 * three remaining placeholder arms (`course_mapping`, `user_mapping`,
 * `sync_progress`) throw for the same reason, because nothing pushes anything
 * for them yet (ADR-008). `HANDLED_ENTITY_TYPES` lists the types that can
 * really be delivered, and a test holds it against the types producers write.
 */
final class ProcessOutboxJob implements ShouldBeUnique, ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Rows one run drains before returning.
     *
     * A row is an external call, so an unbounded loop would let one run occupy
     * the worker for as long as the backlog lasts. Fifty a minute clears a
     * normal backlog within a couple of ticks and leaves the worker responsive.
     */
    public const ROWS_PER_RUN = 50;

    /**
     * Wall-clock budget for one run.
     *
     * The scheduler fires every minute and each row is an external call, so a
     * run that keeps going past the tick stacks the next one on top of it. Rows
     * left unclaimed are not lost — they are simply the next run's work.
     */
    public const TIME_BUDGET_SECONDS = 45;

    /**
     * Entity types this drain can deliver.
     *
     * These are the types `LearningService` writes. Anything outside this list
     * either has no arm in `processRow` at all, or one of the placeholder arms
     * that still throws — and a type with no handler must never be reported as
     * delivered.
     */
    public const HANDLED_ENTITY_TYPES = ['enrollment_push', 'enrollment_revocation'];

    /** The queue-level budget, kept equal to the row budget in Outbox. */
    public int $maxAttempts = Outbox::MAX_ATTEMPTS;

    /**
     * The queue must not re-deliver this job.
     *
     * The rows a run already tried live only in `$attempted`, in memory. A queue
     * retry would replay them seconds later, which is exactly the behaviour the
     * per-row exclusion exists to prevent. The scheduler dispatches a fresh run
     * every minute instead, and each row's own retry delay governs the rest.
     */
    public int $tries = 1;

    /** Longer than the run's own budget, so a slow run is cut short by it first. */
    public int $timeout = 120;

    /**
     * Only one drain may be queued or running.
     *
     * `withoutOverlapping` on the schedule only covers the dispatch; this lock
     * covers the whole life of the job, so a slow run cannot be stacked on by
     * the next tick.
     */
    public int $uniqueFor = 600;

    public function uniqueId(): string
    {
        return 'process-outbox';
    }

    public function handle(): void
    {
        /** @var list<int> $attempted Rows this run already spent an attempt on. */
        $attempted = [];

        // Resolved once per run so a run talks to one client, not one per row.
        $moodle = app(MoodleWebService::class);

        $deadline = now()->addSeconds(self::TIME_BUDGET_SECONDS);

        for ($processed = 0; $processed < self::ROWS_PER_RUN; $processed++) {
            if (now()->greaterThan($deadline)) {
                // Out of time for this tick; the rows left are still claimable.
                Log::warning('The outbox drain used its time budget; the remaining rows are the next run\'s work.', [
                    'processed' => $processed,
                    'budget_seconds' => self::TIME_BUDGET_SECONDS,
                ]);

                return;
            }

            $row = Outbox::claimNext(null, $attempted);

            if ($row === null) {
                // Nothing left to claim — this run is done.
                return;
            }

            $attempted[] = $row->id;

            try {
                $this->processRow($row, $moodle);
                $row->markSucceeded();
            } catch (Throwable $e) {
                Log::error('Outbox row failed; the model decides whether it retries or goes dead.', [
                    'outbox_id' => $row->id,
                    'entity_type' => $row->entity_type,
                    'action' => $row->action,
                    'error' => $e->getMessage(),
                ]);

                // The reason goes on the row as well as the log: staff clearing
                // the screen need to know what failed, not where to look for it.
                $row->recordFailure($e->getMessage());
            }
        }
    }

    /**
     * The job itself died — a database error, or a fatal that no `catch` saw.
     *
     * Rows it had claimed stay `processing`; the stale-claim sweep hands them
     * to the next run after STALE_CLAIM_MINUTES. This exists so the event is
     * visible instead of only inferable from a gap in the logs.
     */
    public function failed(?Throwable $e): void
    {
        Log::error('The outbox drain job failed; any row it claimed will be reclaimed once its claim goes stale.', [
            'error' => $e?->getMessage() ?? 'unknown',
            'reclaim_after_minutes' => Outbox::STALE_CLAIM_MINUTES,
        ]);
    }

    /**
     * Process a single outbox row based on its entity_type and action.
     *
     * The payload is an array (Outbox casts it): a row written before the cast
     * existed still reads back as an array because the column holds JSON text.
     */
    protected function processRow(Outbox $row, MoodleWebService $moodle): void
    {
        $type = $row->entity_type;
        $action = $row->action;
        $payload = is_array($row->payload) ? $row->payload : [];

        match ($type) {
            'enrollment_push' => $this->handleEnrollmentPush($payload, $moodle),
            'enrollment_revocation' => $this->handleEnrollmentRevocation($payload, $moodle),
            'course_mapping' => $this->handleCourseMapping($action, $payload),
            'user_mapping' => $this->handleUserMapping($action, $payload),
            'sync_progress' => $this->handleSyncProgress($action, $payload),
            default => throw new RuntimeException(
                "No outbox handler for entity_type [{$type}] action [{$action}]; the row was not delivered.",
            ),
        };
    }

    /**
     * Enrol a student in their mapped Moodle course.
     *
     * Payload: `enrollment_id`, `moodle_course_id`, `role`.
     *
     * The `userid` Moodle needs comes from the student's provisioning: the
     * `lrn_user_mappings` row for `enrollments.student_id` (docs §3.3), with
     * `enrollments.lms_user_id` as the fallback a previous push recorded. A
     * student who has never been provisioned has no id to enrol, so the row
     * fails instead of enrolling userid 0 or reporting a delivery that never
     * happened.
     *
     * `enrol_manual_enrol_users` is idempotent: enrolling an already-enrolled
     * user updates that enrolment rather than creating a second one, so a
     * replay after a reclaimed claim is safe (docs §3.5).
     *
     * @param  array<string, mixed>  $payload
     */
    private function handleEnrollmentPush(array $payload, MoodleWebService $moodle): void
    {
        $enrollment = $this->enrollmentFrom($payload);
        $role = (string) ($payload['role'] ?? 'student');

        /** @var int|null $roleId */
        $roleId = config("moodle.roles.{$role}");

        if (! is_int($roleId) || $roleId <= 0) {
            throw new RuntimeException(
                "No Moodle role id is configured for [{$role}], so enrolment {$enrollment->id} was not pushed.",
            );
        }

        $userId = $this->moodleUserIdFor($enrollment);

        $moodle->call('enrol_manual_enrol_users', [
            'enrolments' => [[
                'roleid' => $roleId,
                'userid' => $userId,
                'courseid' => $this->moodleCourseIdFrom($payload),
                // Unix timestamps; `timeend = 0` means no end (docs §3.4).
                'timestart' => $enrollment->enrolled_at?->getTimestamp() ?? 0,
                'timeend' => 0,
            ]],
        ]);

        $enrollment->forceFill([
            'lms_user_id' => $userId,
            'lms_synced_at' => now(),
        ])->save();
    }

    /**
     * Remove a student's Moodle enrolment when they are withdrawn or suspended.
     *
     * Payload: `enrollment_id`, `moodle_course_id`.
     *
     * @param  array<string, mixed>  $payload
     */
    private function handleEnrollmentRevocation(array $payload, MoodleWebService $moodle): void
    {
        $enrollment = $this->enrollmentFrom($payload);

        $moodle->call('enrol_manual_unenrol_users', [
            'enrolments' => [[
                'userid' => $this->moodleUserIdFor($enrollment),
                'courseid' => $this->moodleCourseIdFrom($payload),
            ]],
        ]);

        $enrollment->forceFill(['lms_synced_at' => now()])->save();
    }

    /**
     * The enrolment the row acts on.
     *
     * A missing enrolment is a failure, not a success: nothing was revoked or
     * pushed, and silently dropping the row would hide a broken producer.
     *
     * @param  array<string, mixed>  $payload
     */
    private function enrollmentFrom(array $payload): Enrollment
    {
        $id = (int) ($payload['enrollment_id'] ?? 0);
        $enrollment = $id > 0 ? Enrollment::query()->find($id) : null;

        if (! $enrollment instanceof Enrollment) {
            throw new RuntimeException(
                "The outbox payload names enrollment [{$id}], which does not exist; nothing was delivered.",
            );
        }

        return $enrollment;
    }

    /**
     * The Moodle course id the payload names.
     *
     * Moodle wants a numeric course id for both enrolment functions, so a
     * shortname or a nulled mapping is a failure rather than a call with 0.
     *
     * @param  array<string, mixed>  $payload
     */
    private function moodleCourseIdFrom(array $payload): int
    {
        $courseId = $payload['moodle_course_id'] ?? null;

        if (! is_numeric($courseId) || (int) $courseId <= 0) {
            throw new RuntimeException(
                'The outbox payload names no numeric Moodle course id; nothing was delivered.',
            );
        }

        return (int) $courseId;
    }

    /**
     * The Moodle user id for the enrolled student.
     *
     * Provisioning records it in `lrn_user_mappings` (docs §3.3), keyed by the
     * IMS student, so that lookup is the source of truth. `enrollments.lms_user_id`
     * is the fallback: it is what an earlier push recorded on the row itself.
     */
    private function moodleUserIdFor(Enrollment $enrollment): int
    {
        $mapping = LrnUserMapping::byImsStudentId((int) $enrollment->student_id);

        $userId = $mapping === null ? $enrollment->lms_user_id : $mapping->moodle_user_id;

        if ($userId === null || $userId <= 0) {
            throw new RuntimeException(
                "Enrollment [{$enrollment->id}] has no Moodle user id; the student is not provisioned in Moodle yet.",
            );
        }

        return $userId;
    }

    /**
     * Handles course_mapping sync actions.
     *
     * Actions: sync_pull (pull enrollment data from Moodle),
     *          sync_push (push enrollment data to Moodle).
     */
    protected function handleCourseMapping(string $action, mixed $payload): void
    {
        throw new RuntimeException(
            "No course_mapping handler for entity_type [course_mapping] action [{$action}]; the row was not delivered.",
        );
    }

    /**
     * Handles user_mapping sync actions.
     *
     * Actions: create, update (from Moodle WS user operations).
     */
    protected function handleUserMapping(string $action, mixed $payload): void
    {
        throw new RuntimeException(
            "No user_mapping handler for entity_type [user_mapping] action [{$action}]; the row was not delivered.",
        );
    }

    /**
     * Handles sync_progress actions.
     * Records progress snapshot results from Moodle WS calls.
     */
    protected function handleSyncProgress(string $action, mixed $payload): void
    {
        throw new RuntimeException(
            "No sync_progress handler for entity_type [sync_progress] action [{$action}]; the row was not delivered.",
        );
    }
}
