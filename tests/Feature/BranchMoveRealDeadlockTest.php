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
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * One deadlock path: a genuine 40P01 raised by two real Postgres sessions instead
 * of an injected exception. The second session holds the higher-id batch and then
 * asks for the lower one, while the move takes them in ascending order.
 *
 * The move's session uses a 200ms `deadlock_timeout` and the second session 30s, so
 * the move is expected to be the victim and to carry on through its retry; without
 * the retry it would surface a 40P01. Postgres may still abort either backend, so
 * the assertions accept both outcomes and hold the same contract in each: the move
 * completes and staff never see a 500. The retry-exhaustion path (every attempt
 * lost) is injected in BranchMoveDeadlockRetryTest, and the nested-transaction path
 * in BranchMoveTest.
 *
 * Runs only against Postgres: it needs real row locks and a second process.
 */
final class BranchMoveRealDeadlockTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        if (getenv('DB_CONNECTION') !== 'pgsql') {
            $this->markTestSkipped('A real deadlock needs Postgres and a second session.');
        }

        parent::setUp();
    }

    public function test_a_real_deadlock_between_two_connections_does_not_500(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $alpha = Branch::factory()->create(['code' => 'ALPHA']);
        $beta = Branch::factory()->create(['code' => 'BETA']);
        $course = Course::factory()->create(['branch_id' => $alpha->id]);
        $first = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => $alpha->id,
            'code' => 'DEAD-1',
        ]);
        $second = Batch::factory()->create([
            'course_id' => $course->id,
            'branch_id' => $alpha->id,
            'code' => 'DEAD-2',
        ]);

        $root = User::factory()->create(['branch_id' => $alpha->id]);
        $root->assignRole('super_admin');
        $batch = $second;

        $this->actingAs($root);
        app(BranchContext::class)->set(null);

        $connection = DB::connection();
        $connection->statement("SET deadlock_timeout = '200ms'");

        [$child, $ready, $script] = $this->startSecondSession($first, $second);

        $lockQueries = 0;
        $dispatcher = $connection->getEventDispatcher();

        $connection->listen(function (QueryExecuted $query) use (&$lockQueries): void {
            $sql = strtolower($query->sql);

            if (str_contains($sql, 'from "batches"') && str_contains($sql, 'course_id')) {
                $lockQueries++;
            }
        });

        try {
            app(BranchMoveService::class)->move($course, $beta, true);
        } finally {
            $connection->unsetEventDispatcher();

            if ($dispatcher !== null) {
                $connection->setEventDispatcher($dispatcher);
            }

            $connection->statement('SET deadlock_timeout = DEFAULT');

            $child->wait();
            @unlink($ready);
            @unlink($script);
        }

        // Whatever session Postgres picked as the victim, the result here is
        // handled, not a 500 on the app side.
        $this->assertSame(
            $beta->id,
            $course->fresh()->branch_id,
            'The course was not moved on the target branch after the deadlock.',
        );

        if ($child->isSuccessful()) {
            // The move was the victim and the retry ran.
            $this->assertStringContainsString(
                'released',
                $child->getOutput(),
                'The second session should have released both rows for the retry.',
            );
            $this->assertGreaterThanOrEqual(
                2,
                $lockQueries,
                'The deadlock did not abort the move, so it never had to retry.',
            );

            $this->assertSame($beta->id, $first->fresh()->branch_id);
            $this->assertSame($beta->id, $second->fresh()->branch_id);
        } else {
            // The second session was the victim. The move landed on its first
            // attempt, but still without a 500.
            $this->assertSame($beta->id, $batch->fresh()->branch_id);
        }
    }

    /**
     * Starts a separate PHP process that locks the higher-id batch, signals that
     * it is ready, and then asks for the lower-id one to close the cycle.
     *
     * @return array{0: Process, 1: string, 2: string}
     */
    private function startSecondSession(Batch $first, Batch $second): array
    {
        $connection = DB::connection();
        $directory = storage_path('framework/testing');

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $script = $directory.'/deadlock_child.php';
        $ready = $directory.'/deadlock_ready';

        @unlink($ready);

        file_put_contents($script, <<<'PHP'
            <?php
            [, $host, $port, $database, $username, $password, $held, $wanted, $ready] = $argv;

            $pdo = new PDO("pgsql:host={$host};port={$port};dbname={$database}", $username, $password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);

            // Whatever session Postgres picks as the victim, the result here is
            // handled, not a 500 on the app side. This session simply stays in the
            // wait graph long enough for detection to fire.
            $pdo->exec("SET deadlock_timeout = '30s'");

            $pdo->beginTransaction();
            $pdo->query('select id from batches where id = '.(int) $held.' for update');

            file_put_contents($ready, 'ready');

            // Time for the move to take the other batch and block on this one.
            usleep(3_000_000);

            $pdo->query('select id from batches where id = '.(int) $wanted.' for update');
            $pdo->rollBack();

            echo "released\n";
            PHP);

        $child = new Process([
            PHP_BINARY,
            $script,
            (string) $connection->getConfig('host'),
            (string) $connection->getConfig('port'),
            (string) $connection->getDatabaseName(),
            (string) $connection->getConfig('username'),
            (string) $connection->getConfig('password'),
            (string) $second->id,
            (string) $first->id,
            $ready,
        ]);

        $child->setTimeout(30);
        $child->start();

        $deadline = microtime(true) + 10;

        while (! file_exists($ready) && microtime(true) < $deadline) {
            usleep(20_000);
        }

        $this->assertFileExists($ready, 'The second session never took its first lock.');

        return [$child, $ready, $script];
    }
}
