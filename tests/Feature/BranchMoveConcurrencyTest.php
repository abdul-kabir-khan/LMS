<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\BranchMoveService;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\Student;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Proves the explicit FOR UPDATE locks are what hold the guard window shut, for
 * both rows the move locks: the record itself (lock()) and, for a course, the
 * batches that travel with it (lockBatchesFor()).
 *
 * SQLite ignores lockForUpdate, so this test skips itself there; the CI
 * integration job runs it against real Postgres with --fail-on-skipped.
 *
 * The probe fires on the guard's own `select ... from enrollments` — after the
 * locks are taken but *before* the UPDATEs, which have not run yet. A second
 * connection then tries to insert an enrolment with a lock timeout:
 *
 * - with the lock, Postgres answers 55P03 (lock_not_available);
 * - without it, the insert succeeds (nothing holds the row yet) and the test
 *   fails.
 *
 * The instrumentation is entirely test-side (a connection query listener), so no
 * production hook exists solely for tests.
 *
 * DatabaseMigrations (not RefreshDatabase) is required: RefreshDatabase wraps the
 * test in a transaction, and the second connection could not see the fixtures at
 * all — the insert would fail on the foreign key instead of waiting on the lock.
 */
final class BranchMoveConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row-level locks are only observable against Postgres.');
        }
    }

    public function test_the_guard_window_is_held_by_the_explicit_row_lock(): void
    {
        [$batch, $student, $alpha, $beta] = $this->fixtures();

        $result = $this->moveWhileProbing(
            $batch,
            $beta,
            includeBatches: false,
            enrolment: $this->enrolment($batch, $student, $alpha),
        );

        $this->assertTrue($result['attempted'], 'The guard never counted enrolments, so nothing was observed.');
        $this->assertSame(
            '55P03',
            $result['outcome'],
            'The guard window was not locked: the concurrent insert succeeded instead of timing out.',
        );
    }

    public function test_a_course_move_holds_its_batches_locked_through_the_guard(): void
    {
        [$batch, $student, $alpha, $beta] = $this->fixtures();

        $course = $batch->course;

        $result = $this->moveWhileProbing(
            $course,
            $beta,
            includeBatches: true,
            enrolment: $this->enrolment($batch, $student, $alpha),
        );

        $this->assertTrue($result['attempted'], 'The guard never counted enrolments, so nothing was observed.');
        $this->assertSame(
            '55P03',
            $result['outcome'],
            'The batches were not locked: the concurrent insert succeeded instead of timing out.',
        );
    }

    public function test_a_student_move_holds_its_row_locked_through_the_guard(): void
    {
        [$batch, $student, $alpha, $beta] = $this->fixtures();

        $result = $this->moveWhileProbing(
            $student,
            $beta,
            includeBatches: false,
            enrolment: $this->enrolment($batch, $student, $alpha),
        );

        $this->assertTrue($result['attempted'], 'The guard never counted enrolments, so nothing was observed.');
        $this->assertSame(
            '55P03',
            $result['outcome'],
            'The student row was not locked: the concurrent insert succeeded instead of timing out.',
        );
    }

    /** @return array{Batch, Student, Branch, Branch} */
    private function fixtures(): array
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $alpha = Branch::factory()->create(['code' => 'ALPHA']);
        $beta = Branch::factory()->create(['code' => 'BETA']);
        $course = Course::factory()->create(['branch_id' => $alpha->id]);
        $batch = Batch::factory()->create(['course_id' => $course->id, 'branch_id' => $alpha->id]);
        $student = Student::factory()->create(['branch_id' => $alpha->id]);

        $root = User::factory()->create(['branch_id' => $alpha->id]);
        $root->assignRole('super_admin');

        $this->actingAs($root);
        app(BranchContext::class)->set(null);

        return [$batch, $student, $alpha, $beta];
    }

    /** @return array<string, mixed> */
    private function enrolment(Batch $batch, Student $student, Branch $alpha): array
    {
        return [
            'branch_id' => $alpha->id,
            'student_id' => $student->id,
            'batch_id' => $batch->id,
            'enrolled_at' => now()->toDateString(),
            'status' => 'active',
        ];
    }

    /**
     * Runs the move inside an outer transaction, and on the guard's own enrolment
     * query fires one insert from a second connection.
     *
     * 55P03 is lock_not_available specifically: a broken fixture would have
     * answered with a foreign-key or null violation instead, so the code also
     * proves the fixtures are sound.
     *
     * @param  array<string, mixed>  $enrolment
     * @return array{attempted: bool, outcome: string|null}
     */
    private function moveWhileProbing(Model $record, Branch $target, bool $includeBatches, array $enrolment): array
    {
        // A second, independent PDO connection: this is the concurrent writer.
        config()->set('database.connections.pgsql_probe', config('database.connections.pgsql'));
        $probe = DB::connection('pgsql_probe');
        $probe->statement("SET lock_timeout = '750ms'");

        $attempted = false;
        $outcome = null;

        $first = DB::connection();
        $dispatcher = $first->getEventDispatcher();

        $first->listen(function (QueryExecuted $query) use (&$attempted, &$outcome, $probe, $enrolment): void {
            if ($attempted) {
                return;
            }

            $sql = strtolower($query->sql);

            // The guard's count, not the probe's own insert.
            if (! str_starts_with($sql, 'select') || ! str_contains($sql, 'enrollments')) {
                return;
            }

            $attempted = true;

            try {
                $probe->table('enrollments')->insert($enrolment);
                $outcome = 'inserted';
            } catch (QueryException $exception) {
                $outcome = $exception->errorInfo[0] ?? 'unknown';
            }
        });

        $first->beginTransaction();

        try {
            app(BranchMoveService::class)->move($record, $target, $includeBatches);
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
