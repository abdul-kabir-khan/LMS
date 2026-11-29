<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Admissions\Actions\IssueAdmissionOfferAction;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Models\Application;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Proves that the seat count is taken while the batch row is locked, which is
 * what stops two callers selling the last seat (ROADMAP Phase 3).
 *
 * SQLite compiles FOR UPDATE away, so this skips itself there; the CI
 * integration job runs it against Postgres with --fail-on-skipped.
 *
 * The probe fires on the guard's own seat count — after the batch lock is taken
 * but before anything is inserted — and tries the same insert from a second
 * connection with a short lock timeout:
 *
 * - with the lock, the insert waits and Postgres answers 55P03;
 * - without it, the insert succeeds and the test fails.
 *
 * DatabaseMigrations (not RefreshDatabase) is required: RefreshDatabase wraps the
 * test in a transaction, and the second connection could not see the fixtures —
 * the insert would fail on the foreign key instead of waiting on the lock.
 */
final class BatchCapacityConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row-level locks are only observable against Postgres.');
        }

        // The offer action notifies the applicant; without this the test dials a
        // real SMTP host, which makes it depend on a mail catcher being up.
        Notification::fake();

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_the_seat_count_locks_the_batch_row_against_a_concurrent_enrollment(): void
    {
        [$branch, $batch] = $this->fixtures(capacity: 1);

        $student = Student::factory()->create(['branch_id' => $branch->id]);
        $rival = Student::factory()->create(['branch_id' => $branch->id]);

        $result = $this->whileCountingSeats(
            fn (): mixed => app(EnrollmentService::class)->enroll($student, $batch),
            $this->enrollmentRow($rival, $batch, $branch),
        );

        $this->assertTrue($result['attempted'], 'The seat count never ran, so nothing was observed.');
        $this->assertSame(
            '55P03',
            $result['outcome'],
            'The batch row was not locked while its seats were counted: the concurrent enrollment succeeded instead of timing out.',
        );
    }

    public function test_issuing_an_offer_locks_the_batch_while_it_counts_held_seats(): void
    {
        [$branch, $batch, $course] = $this->fixtures(capacity: 1);

        $applicant = User::factory()->create(['branch_id' => $branch->id]);
        $officer = User::factory()->create(['branch_id' => $branch->id]);

        $application = Application::query()->create([
            'branch_id' => $branch->id,
            'applicant_user_id' => $applicant->id,
            'course_id' => $course->id,
            'status' => ApplicationStatus::Approved,
            'source' => 'web',
            'submitted_at' => now(),
        ]);

        $rival = Student::factory()->create(['branch_id' => $branch->id]);

        $result = $this->whileCountingSeats(
            fn (): mixed => app(IssueAdmissionOfferAction::class)->handle($application, $batch, $officer),
            $this->enrollmentRow($rival, $batch, $branch),
        );

        $this->assertTrue($result['attempted'], 'The seat count never ran, so nothing was observed.');
        $this->assertSame(
            '55P03',
            $result['outcome'],
            'The batch row was not locked while the offer counted held seats: a concurrent enrollment could take the last one.',
        );
    }

    /** @return array{Branch, Batch, Course} */
    private function fixtures(int $capacity): array
    {
        $branch = Branch::factory()->create(['code' => 'CAP']);
        $course = Course::factory()->create(['branch_id' => $branch->id]);

        $batch = Batch::factory()->create([
            'branch_id' => $branch->id,
            'course_id' => $course->id,
            'code' => 'CAP-01',
            'capacity' => $capacity,
            'status' => BatchStatus::Planned,
            'mode' => CourseMode::Physical,
        ]);

        return [$branch, $batch, $course];
    }

    /** @return array<string, mixed> */
    private function enrollmentRow(Student $student, Batch $batch, Branch $branch): array
    {
        return [
            'branch_id' => $branch->id,
            'student_id' => $student->id,
            'batch_id' => $batch->id,
            'enrolled_at' => now()->toDateString(),
            'status' => 'active',
        ];
    }

    /**
     * Runs $run inside an outer transaction, and on its seat-count query fires
     * one enrollment insert from a second connection.
     *
     * 55P03 is lock_not_available specifically: a broken fixture would have
     * answered with a foreign-key or null violation instead.
     *
     * @param  callable(): mixed  $run
     * @param  array<string, mixed>  $row
     * @return array{attempted: bool, outcome: string|null}
     */
    private function whileCountingSeats(callable $run, array $row): array
    {
        // A second, independent PDO connection: this is the concurrent writer.
        config()->set('database.connections.pgsql_probe', config('database.connections.pgsql'));
        $probe = DB::connection('pgsql_probe');
        $probe->statement("SET lock_timeout = '750ms'");

        $attempted = false;
        $outcome = null;

        $first = DB::connection();
        $dispatcher = $first->getEventDispatcher();

        $first->listen(function (QueryExecuted $query) use (&$attempted, &$outcome, $probe, $row): void {
            if ($attempted) {
                return;
            }

            $sql = strtolower($query->sql);

            // The guard's seat count, not the duplicate check or the probe itself.
            if (! str_starts_with($sql, 'select') || ! str_contains($sql, 'enrollments') || ! str_contains($sql, 'count(')) {
                return;
            }

            $attempted = true;

            try {
                $probe->table('enrollments')->insert($row);
                $outcome = 'inserted';
            } catch (QueryException $exception) {
                $outcome = $exception->errorInfo[0] ?? 'unknown';
            }
        });

        $first->beginTransaction();

        try {
            $run();
        } finally {
            // Drop the listener again: it must not leak into other tests.
            $first->unsetEventDispatcher();

            if ($dispatcher !== null) {
                $first->setEventDispatcher($dispatcher);
            }

            $first->rollBack();
        }

        return ['attempted' => $attempted, 'outcome' => $outcome];
    }
}
