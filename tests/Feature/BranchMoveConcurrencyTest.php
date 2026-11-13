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
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Proves a concurrent enrolment insert is blocked while a move is in flight.
 *
 * SQLite silently ignores lockForUpdate, so this test skips itself there; it runs
 * in the CI integration job against the real Postgres service.
 *
 * Scope, stated honestly: it proves the guarantee (an insert cannot land while a
 * move holds the row), not the mechanism in isolation. Removing the explicit
 * `lockForUpdate()` from the service does not make this test fail, because the
 * UPDATE that follows the guard takes the same row lock; the explicit lock's own
 * job is to freeze the counts the guard reads, which needs either two processes
 * paused at that point or an injected hook to observe.
 *
 * DatabaseMigrations (not RefreshDatabase) is required: RefreshDatabase wraps the
 * test in a transaction, and a second connection could then not see the fixture
 * rows at all — the insert would fail on the foreign key instead of waiting on
 * the row lock, which is exactly what this test must distinguish.
 */
final class BranchMoveConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_the_move_lock_blocks_a_concurrent_enrolment_insert(): void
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

        $first = DB::connection();
        $first->beginTransaction();

        try {
            // The service opens a savepoint; the outer transaction keeps the row
            // locks held after the move returns.
            app(BranchMoveService::class)->move($batch, $beta);

            try {
                $probe->table('enrollments')->insert($enrolment);
                $this->fail('The insert should have waited on the locked batch row.');
            } catch (QueryException $exception) {
                $this->assertSame(
                    '55P03',
                    $exception->errorInfo[0] ?? null,
                    'Expected lock_not_available from the lock timeout, not a foreign-key error.',
                );
            }
        } finally {
            $first->rollBack();
        }

        // Once the move's transaction is gone the same insert succeeds, so the
        // block came from the lock and not from a broken fixture.
        $probe->table('enrollments')->insert($enrolment);

        $this->assertDatabaseHas('enrollments', [
            'batch_id' => $batch->id,
            'student_id' => $student->id,
        ]);
    }
}
