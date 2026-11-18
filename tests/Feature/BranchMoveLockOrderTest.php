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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Guards the deterministic row-lock order of a branch move.
 *
 * A move must claim the rows it is about to change in the same order every time:
 * the moving record first, then its batches by ascending id. Two concurrent moves
 * that claim overlapping rows in opposite order deadlock, and that never shows up
 * in a move's result — the functional tests stay green while the ascending-id
 * batch lock is quietly dropped, or a second, unordered lock is introduced beside
 * it.
 *
 * This test records the row locks one real move takes and fails when their
 * sequence is not the one declared in LOCK_PLAN, or when a lock that can cover
 * more than one row has no ordering. Only bindings for the locked id column are
 * read — an "id = ?" predicate or an "id in (...)" list — so an unrelated
 * branch_id (or course_id) predicate in the same statement cannot break the
 * ascending check. The id-list shape is exercised by a FOR UPDATE of its own, so
 * the reader cannot quietly see nothing and let that check pass unproven.
 *
 * Postgres-only: SQLite compiles "for update" away, so there are no row locks to
 * observe there.
 */
final class BranchMoveLockOrderTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The row-lock plan of a course move that carries its batches, in the order
     * the locks are taken.
     *
     * A new lock belongs here only once the move has been shown to take its rows
     * in an order that is the same for every move, and ADR-018 has been extended
     * with it.
     *
     * @var list<string>
     */
    private const LOCK_PLAN = [
        'courses',
        'batches',
    ];

    /** @var list<array{table: string, sql: string, ids: list<int>}> */
    private array $locks = [];

    private Branch $alpha;

    private Branch $beta;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row-lock order is only observable on Postgres.');
        }

        config()->set('institute.require_mfa', false);

        $this->seed(RolesAndPermissionsSeeder::class);
        app(BranchContext::class)->clear();

        $this->alpha = Branch::factory()->create(['code' => 'ALPHA', 'name' => 'Alpha Campus']);
        $this->beta = Branch::factory()->create(['code' => 'BETA', 'name' => 'Beta Campus']);

        $this->superAdmin = User::factory()->create(['branch_id' => $this->alpha->id]);
        $this->superAdmin->assignRole('super_admin');

        $this->actingAs($this->superAdmin);
        app(BranchContext::class)->set(null);
    }

    protected function tearDown(): void
    {
        app(BranchContext::class)->clear();

        parent::tearDown();
    }

    public function test_a_course_move_takes_its_row_locks_in_the_declared_order(): void
    {
        $locks = $this->courseMoveLocks();

        $this->assertSame(
            self::LOCK_PLAN,
            array_column($locks, 'table'),
            'A branch move must lock its rows in one fixed order. If a lock was added or moved, decide where it belongs in that order, keep every move taking shared rows the same way, and record it here with ADR-018.',
        );

        foreach ($locks as $lock) {
            $this->assertSame(
                self::sorted($lock['ids']),
                $lock['ids'],
                "The {$lock['table']} lock must request its rows in ascending id order; an unordered lock can deadlock against a concurrent move that claims the same rows in the other order.",
            );

            if (count($lock['ids']) === 1) {
                continue;
            }

            $this->assertMatchesRegularExpression(
                '/order\s+by\s+"?\bid"?\s+asc/i',
                $lock['sql'],
                "The {$lock['table']} lock can cover more than one row and must order by id, otherwise Postgres is free to hand the rows over in a different order on another run.",
            );
        }
    }

    public function test_a_move_locks_its_batches_once_instead_of_once_per_batch(): void
    {
        $locks = $this->courseMoveLocks(batchCount: 4);

        $batchLocks = array_values(array_filter(
            $locks,
            static fn (array $lock): bool => $lock['table'] === 'batches',
        ));

        $this->assertCount(
            1,
            $batchLocks,
            'A move must lock all of its batches in one ordered statement; locking them row by row reintroduces an order that depends on the loop.',
        );

        $this->assertMatchesRegularExpression(
            '/order\s+by\s+"?\bid"?\s+asc/i',
            $batchLocks[0]['sql'],
            'The single batch lock must order by id so concurrent moves acquire the same rows in the same sequence.',
        );
    }

    public function test_a_lock_that_names_its_rows_by_id_list_has_every_id_read(): void
    {
        $course = Course::factory()->create([
            'branch_id' => $this->alpha->id,
            'code' => 'LOCK-IN',
            'slug' => 'lock-in',
        ]);

        $ids = [];

        for ($index = 1; $index <= 3; $index++) {
            $ids[] = (int) Batch::factory()->create([
                'course_id' => $course->id,
                'branch_id' => $this->alpha->id,
                'code' => 'LOCK-IN-B'.$index,
            ])->getKey();
        }

        // The shape a lock would take if a move ever claimed several rows of one
        // table at once: a real FOR UPDATE over an "id in (...)" list.
        $locks = $this->recordQueries(function () use ($ids): void {
            DB::table('batches')
                ->whereIn('id', $ids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
        });

        $this->assertCount(1, $locks, 'The fixture issues exactly one locking statement.');

        $this->assertSame(
            $ids,
            $locks[0]['ids'],
            'Every id of an "id in (...)" lock must be read, otherwise a multi-row lock would be checked against nothing and the ascending-order assertion would pass unproven.',
        );
    }

    /**
     * @return list<array{table: string, sql: string, ids: list<int>}>
     */
    private function courseMoveLocks(int $batchCount = 2): array
    {
        $course = Course::factory()->create([
            'branch_id' => $this->alpha->id,
            'code' => 'LOCK-'.$batchCount,
            'slug' => 'lock-'.$batchCount,
        ]);

        for ($index = 1; $index <= $batchCount; $index++) {
            Batch::factory()->create([
                'course_id' => $course->id,
                'branch_id' => $this->alpha->id,
                'code' => 'LOCK-'.$batchCount.'-B'.$index,
            ]);
        }

        return $this->recordQueries(function () use ($course): void {
            app(BranchMoveService::class)->move($course, $this->beta, includeBatches: true);
        });
    }

    /**
     * The row locks taken by the statements $run issues, in execution order.
     *
     * @return list<array{table: string, sql: string, ids: list<int>}>
     */
    private function recordQueries(\Closure $run): array
    {
        $connection = DB::connection();
        $dispatcher = $connection->getEventDispatcher();

        $this->locks = [];

        $connection->listen(function (QueryExecuted $query): void {
            $this->recordLock($query);
        });

        try {
            $run();
        } finally {
            $connection->unsetEventDispatcher();

            if ($dispatcher !== null) {
                $connection->setEventDispatcher($dispatcher);
            }
        }

        return $this->locks;
    }

    private function recordLock(QueryExecuted $query): void
    {
        if (preg_match('/\bfor\s+(?:no\s+key\s+)?update\b|\bfor\s+share\b/i', $query->sql) !== 1) {
            return;
        }

        if (preg_match('/\bfrom\s+"?([a-z_]+)"?/i', $query->sql, $table) !== 1) {
            return;
        }

        $this->locks[] = [
            'table' => $table[1],
            'sql' => $query->sql,
            'ids' => self::idBindings($query->sql, $query->bindings),
        ];
    }

    /**
     * The bindings bound to the locked id column only: an id equality predicate or
     * an "id in (...)" list. Every other predicate in the statement is ignored.
     *
     * @param  array<array-key, mixed>  $bindings
     * @return list<int>
     */
    private static function idBindings(string $sql, array $bindings): array
    {
        preg_match_all('/"?\bid"?\s*(?:=\s*\?|in\s*\([^)]*\))/i', $sql, $matched, PREG_OFFSET_CAPTURE);

        $group = is_array($matched[0] ?? null) ? $matched[0] : [];
        $values = array_values($bindings);
        $placeholders = self::placeholderPositions($sql);

        $ids = [];

        foreach ($group as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $start = (int) ($entry[1] ?? 0);
            $end = $start + strlen((string) ($entry[0] ?? ''));

            foreach ($placeholders as $position => $offset) {
                if ($offset < $start || $offset >= $end) {
                    continue;
                }

                $value = $values[$position] ?? null;

                if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                    $ids[] = (int) $value;
                }
            }
        }

        return $ids;
    }

    /**
     * @return list<int>
     */
    private static function placeholderPositions(string $sql): array
    {
        $positions = [];

        $offset = 0;

        while (($position = strpos($sql, '?', $offset)) !== false) {
            $positions[] = $position;
            $offset = $position + 1;
        }

        return $positions;
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private static function sorted(array $ids): array
    {
        $sorted = $ids;
        sort($sorted);

        return $sorted;
    }
}
