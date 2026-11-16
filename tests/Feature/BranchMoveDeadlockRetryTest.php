<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Course;
use App\Modules\Platform\Models\Branch;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Services\BranchMoveService;
use App\Modules\Platform\Support\BranchContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use PDOException;
use Tests\TestCase;

/**
 * A deadlock (Postgres 40P01) must not escape as a 500: the move is retried and
 * normally succeeds on the second attempt.
 *
 * DatabaseMigrations, not RefreshDatabase: Laravel can only retry a *top-level*
 * transaction. Inside an outer transaction it cannot know how much of the work to
 * undo, so it raises DeadlockException instead of retrying. A real request runs at
 * level 1, which is what this test reproduces.
 *
 * The deadlock is injected on the batch lock query — the first statement of the
 * move that touches shared rows — rather than by racing two transactions, so the
 * retry path is deterministic instead of timing-dependent.
 */
final class BranchMoveDeadlockRetryTest extends TestCase
{
    use DatabaseMigrations;

    public function test_a_deadlock_on_the_first_attempt_is_retried(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $alpha = Branch::factory()->create(['code' => 'ALPHA']);
        $beta = Branch::factory()->create(['code' => 'BETA']);
        $course = Course::factory()->create(['branch_id' => $alpha->id]);
        $batch = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => $alpha->id,
            'code' => 'DL-1',
        ]);

        $root = User::factory()->create(['branch_id' => $alpha->id]);
        $root->assignRole('super_admin');

        $this->actingAs($root);
        app(BranchContext::class)->set(null);

        $connection = DB::connection();
        $dispatcher = $connection->getEventDispatcher();
        $failures = 0;
        $attempts = 0;

        $connection->listen(function (QueryExecuted $query) use (&$failures, &$attempts): void {
            $sql = strtolower($query->sql);

            // The lock query only; the guard's collision check also reads batches.
            if (! str_contains($sql, 'from "batches"') || ! str_contains($sql, 'course_id')) {
                return;
            }

            $attempts++;

            if ($failures > 0) {
                return;
            }

            $failures++;

            // Exactly what Postgres raises when two transactions cross their locks.
            throw new QueryException(
                $query->connectionName,
                $query->sql,
                $query->bindings,
                new PDOException('SQLSTATE[40P01]: deadlock detected'),
            );
        });

        try {
            app(BranchMoveService::class)->move($course, $beta, true);
        } finally {
            $connection->unsetEventDispatcher();

            if ($dispatcher !== null) {
                $connection->setEventDispatcher($dispatcher);
            }
        }

        $this->assertSame(1, $failures, 'The simulated deadlock never fired.');
        $this->assertSame(2, $attempts, 'The move was not retried after the deadlock.');
        $this->assertSame($beta->id, $course->fresh()->branch_id);
        $this->assertSame($beta->id, $batch->fresh()->branch_id);
    }
}
