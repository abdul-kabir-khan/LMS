<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Platform\Models\Branch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The upgrade path for the outbox's branch column.
 *
 * The backfill only runs when the column is added, so a freshly migrated test
 * database never reaches it: every row is written after the column exists. This
 * test reverts to the pre-branch schema with the migration's own `down()`, fills
 * the table the way production will hold it — enrolment work with no branch —
 * and replays `up()`.
 */
final class OutboxBranchBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_migration_stamps_existing_enrolment_jobs_from_their_enrolment(): void
    {
        $migration = require database_path('migrations/2026_11_29_000001_add_branch_to_outbox_table.php');

        // Back to the schema the migration meets in production.
        $migration->down();

        $this->assertFalse(Schema::hasColumn('outbox', 'branch_id'));

        $lahore = Branch::factory()->create();
        $multan = Branch::factory()->create();

        $lahoreEnrollment = Enrollment::factory()->create(['branch_id' => $lahore->id]);
        $multanEnrollment = Enrollment::factory()->create(['branch_id' => $multan->id]);

        $push = $this->legacyRow('enrollment_push', $lahoreEnrollment->id);
        $revocation = $this->legacyRow('enrollment_revocation', $multanEnrollment->id);

        // An enrolment that no longer exists, and a type the backfill does not handle.
        $orphan = $this->legacyRow('enrollment_push', 999_999);
        $otherEntity = $this->legacyRow('course_mapping', $lahoreEnrollment->id);

        $migration->up();

        $this->assertSame($lahore->id, $this->branchOf($push));
        $this->assertSame($multan->id, $this->branchOf($revocation));
        $this->assertNull($this->branchOf($orphan), 'An unknown enrolment must stay institute-owned rather than guess a branch.');
        $this->assertNull($this->branchOf($otherEntity), 'Only enrolment work is backfilled.');
    }

    public function test_the_follow_up_migration_places_rows_a_producer_left_unstamped(): void
    {
        $migration = require database_path('migrations/2026_12_01_000001_backfill_outbox_branch_ids.php');

        $lahore = Branch::factory()->create();
        $enrollment = Enrollment::factory()->create(['branch_id' => $lahore->id]);

        // Written after the column existed, by a producer that did not stamp the
        // branch. The column migration only backfills while it adds the column,
        // so nothing else would ever reach this row.
        $row = $this->legacyRow('enrollment_push', $enrollment->id);

        $migration->up();

        $this->assertSame($lahore->id, $this->branchOf($row));
    }

    public function test_the_follow_up_migration_uses_the_enrolment_the_payload_names(): void
    {
        $migration = require database_path('migrations/2026_12_01_000001_backfill_outbox_branch_ids.php');

        $multan = Branch::factory()->create();
        $enrollment = Enrollment::factory()->create(['branch_id' => $multan->id]);

        // The worker delivers from `payload.enrollment_id`, so a legacy producer
        // could name the enrolment there and something else in `entity_id`.
        $id = DB::table('outbox')->insertGetId([
            'entity_type' => 'enrollment_revocation',
            'entity_id' => 999_999,
            'action' => 'revoke',
            'payload' => json_encode(['enrollment_id' => $enrollment->id]),
            'idempotency_key' => 'revocation:payload-only',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertSame($multan->id, $this->branchOf((object) ['id' => $id]));
    }

    public function test_the_follow_up_migration_leaves_rows_it_cannot_place_alone(): void
    {
        $migration = require database_path('migrations/2026_12_01_000001_backfill_outbox_branch_ids.php');

        $orphan = $this->legacyRow('enrollment_push', 999_999);
        $otherEntity = $this->legacyRow('course_mapping', 1);

        $migration->up();

        $this->assertNull($this->branchOf($orphan), 'A row whose record is gone must stay institute-owned.');
        $this->assertNull($this->branchOf($otherEntity), 'Only enrolment work has a record to read a branch from.');
    }

    public function test_the_follow_up_migration_crosses_a_chunk_boundary(): void
    {
        $migration = require database_path('migrations/2026_12_01_000001_backfill_outbox_branch_ids.php');

        $firstBranch = Branch::factory()->create();
        $secondBranch = Branch::factory()->create();

        // Chunk size 5000 shipped: rows 1-5000 in one chunk, the next two in the next.
        // `chunkById` must continue from the last id it saw; an off-by-one would leave
        // every row after the first chunk silently unplaced — the whole population of a busy queue.
        $firstEnrollment = Enrollment::factory()->create(['branch_id' => $firstBranch->id]);
        $this->bulkLegacyRows(5000, 'enrollment_push', $firstEnrollment->id);

        $secondEnrollment = Enrollment::factory()->create(['branch_id' => $secondBranch->id]);
        $this->bulkLegacyRows(2, 'enrollment_push', $secondEnrollment->id);

        $migration->up();

        $this->assertSame(
            0,
            DB::table('outbox')->whereNull('branch_id')->count(),
            'Rows after the chunk boundary must be placed too.',
        );
        $this->assertSame(5000, DB::table('outbox')->where('branch_id', $firstBranch->id)->count());
        $this->assertSame(2, DB::table('outbox')->where('branch_id', $secondBranch->id)->count());
    }

    /** Insert `$count` unplaced rows of one entity type, in batches. */
    private function bulkLegacyRows(int $count, string $entityType, int $entityId): void
    {
        $now = now();

        foreach (array_chunk(range(1, $count), 100) as $batch) {
            DB::table('outbox')->insert(array_map(fn (): array => [
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'action' => 'push',
                'idempotency_key' => Str::uuid(),
                'created_at' => $now,
                'updated_at' => $now,
            ], $batch));
        }
    }

    /** A row as the pre-branch schema held it: it names the enrolment it acts on
     * and carries no branch of its own.
     *
     * @return object{id: int}
     */
    private function legacyRow(string $entityType, int $entityId): object
    {
        $id = DB::table('outbox')->insertGetId([
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => 'push',
            'idempotency_key' => $entityType.':'.$entityId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (object) ['id' => $id];
    }

    private function branchOf(object $row): ?int
    {
        $branchId = DB::table('outbox')->where('id', $row->id)->value('branch_id');

        return $branchId === null ? null : (int) $branchId;
    }
}
