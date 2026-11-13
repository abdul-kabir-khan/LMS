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
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Proves the explicit FOR UPDATE lock is what holds the guard window shut.
 *
 * SQLite ignores lockForUpdate, so this test skips itself there; the CI
 * integration job runs it against real Postgres with --fail-on-skipped.
 *
 * The probe fires on the guard's own `select ... from enrollments` — after the
 * lock is taken but *before* the UPDATE, which has not run yet. A second
 * connection then tries to insert an enrolment with a lock timeout:
 *
 * - with the explicit lock, Postgres answers 55P03 (lock_not_available);
 * - without it, the insert succeeds (nothing holds the batch row yet) and this
 *   test fails.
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

    public function test_the_guard_window_is_held_by_the_explicit_row_lock(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row-level locks are only observable against Postgres.');
        }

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

        // A second, independent PDO connection: this is the concurrent writer.
        config()->set('database.connections.pgsql_probe', config('database.connections.pgsql'));
        $probe = DB::connection('pgsql_probe');
        $probe->statement("SET lock_timeout = '750ms'");

        $enrolment = [
            'branch_id' => $alpha->id,
            'student_id' => $student->id,
            'batch_id' => $batch->id,
            'enrolled_at' => now()->toDateString(),
            'status' => 'active',
        ];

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
            app(BranchMoveService::class)->move($batch, $beta);
        } finally {
            // Drop the listener again: it must not leak into other tests.
            $first->unsetEventDispatcher();

            if ($dispatcher !== null) {
                $first->setEventDispatcher($dispatcher);
            }

            $first->rollBack();
        }

        $this->assertTrue($attempted, 'The guard never counted enrolments, so nothing was observed.');
        $this->assertSame(
            '55P03',
            $outcome,
            'The guard window was not locked: the concurrent insert succeeded instead of timing out.',
        );

        // Fixtures are sound: the same insert works once no move is holding a lock.
        $probe->table('enrollments')->insert($enrolment);

        $this->assertDatabaseHas('enrollments', [
            'batch_id' => $batch->id,
            'student_id' => $student->id,
        ]);
    }
}
