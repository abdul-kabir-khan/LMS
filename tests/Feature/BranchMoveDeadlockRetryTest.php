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
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The deadlock contract, path by path. This file owns two of them:
 *
 * 1. A move with no contention is untouched by the retry wrapper.
 * 2. A deadlock that loses every attempt becomes a retryable validation error
 *    (`platform.branch.concurrent_move`) with nothing half-moved. No real deadlock
 *    reproduces exhaustion reliably, so the 40P01 is injected on each attempt.
 *
 * The other two paths are proved elsewhere, because each needs a different fixture:
 * a deadlock the move survives by retrying is proved against two real Postgres
 * sessions in BranchMoveRealDeadlockTest, and a deadlock inside a caller's own
 * transaction — where Laravel will not replay — is proved in
 * BranchMoveTest::test_a_deadlock_inside_a_caller_transaction_is_a_retryable_validation_error.
 */
final class BranchMoveDeadlockRetryTest extends TestCase
{
    use DatabaseMigrations;

    public function test_a_course_move_without_contention_is_unaffected_by_the_retry_wrapper(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        Branch::factory()->create(['code' => 'ALPHA']);
        Branch::factory()->create(['code' => 'BETA']);
        $course = Course::factory()->create(['branch_id' => 1]);
        $batch = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => 1,
            'code' => 'DL-1',
        ]);

        $root = User::factory()->create(['branch_id' => 1]);
        $root->assignRole('super_admin');

        $this->actingAs($root);
        app(BranchContext::class)->set(null);

        app(BranchMoveService::class)->move($course, Branch::firstWhere('code', 'BETA'), true);

        $this->assertSame(2, $course->fresh()->branch_id);
        $this->assertSame(2, $batch->fresh()->branch_id);
    }

    /**
     * Every attempt deadlocks, so the retry budget is exhausted. Staff must get the
     * retryable validation error rather than a 500, and nothing may be half-moved.
     */
    public function test_a_deadlock_that_loses_every_retry_is_a_retryable_validation_error(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $alpha = Branch::factory()->create(['code' => 'ALPHA']);
        $beta = Branch::factory()->create(['code' => 'BETA']);
        $course = Course::factory()->create(['branch_id' => $alpha->id]);
        $batch = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => $alpha->id,
            'code' => 'DL-EX-1',
        ]);

        $root = User::factory()->create(['branch_id' => $alpha->id]);
        $root->assignRole('super_admin');

        $this->actingAs($root);
        app(BranchContext::class)->set(null);

        $connection = DB::connection();
        $dispatcher = $connection->getEventDispatcher();
        $attempts = 0;

        // The batch lock is the first statement inside the transaction that depends
        // on the locked course, so failing it fails the attempt before any write.
        $connection->listen(function (QueryExecuted $query) use (&$attempts): void {
            $sql = strtolower($query->sql);

            if (! str_contains($sql, 'from "batches"') || ! str_contains($sql, 'course_id')) {
                return;
            }

            $attempts++;

            throw new QueryException(
                $query->connectionName,
                $query->sql,
                $query->bindings,
                new \PDOException('SQLSTATE[40P01]: deadlock detected'),
            );
        });

        try {
            app(BranchMoveService::class)->move($course, $beta, true);
            $this->fail('A deadlock that survives every retry must surface as a validation error.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                __('platform.branch.concurrent_move'),
                $exception->errors()['branch_id'][0] ?? null,
            );
        } finally {
            $connection->unsetEventDispatcher();

            if ($dispatcher !== null) {
                $connection->setEventDispatcher($dispatcher);
            }
        }

        // TRANSACTION_ATTEMPTS is 5, so the move replayed itself four more times
        // before giving up; the assertion is what separates this from a first-failure
        // test.
        $this->assertSame(5, $attempts, 'Every transaction attempt must have been tried and lost.');
        $this->assertSame($alpha->id, $course->fresh()->branch_id);
        $this->assertSame($alpha->id, $batch->fresh()->branch_id);
    }
}
