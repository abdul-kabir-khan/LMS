<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Rows read per chunk: one read, then one update per branch in it. */
    private const CHUNK = 5000;

    /** Ids per UPDATE: keeps the bind list well inside every driver's limit. */
    private const IDS_PER_UPDATE = 1000;

    /**
     * Place outbox rows the first backfill could not reach.
     *
     * The column migration only backfills while it adds `outbox.branch_id`, so a
     * database that has already run it never sees those rows again. Producers
     * stamped the branch in a later change, and rows written in between — still
     * queued, retrying or dead — kept a null branch, which made them
     * institute-level only: the branch whose student they name could not see or
     * clear its own work.
     *
     * This runs the same placement again, idempotently, for rows still
     * unassigned. It is deliberately wrong-proof rather than complete: a row
     * whose record is gone stays null (institute-owned) and can be placed from
     * the Integration Issues screen, where an institute-level actor decides. A
     * guess here would hand one branch's student data to another.
     *
     * The payload is the source of truth, not `entity_id`: the worker delivers
     * from `payload.enrollment_id`, and a legacy producer could name the
     * enrolment only there. `entity_id` is the fallback.
     */
    public function up(): void
    {
        // `hasColumn` also proves the table exists; enrolments is where every
        // branch in this backfill comes from.
        if (! Schema::hasColumn('outbox', 'branch_id') || ! Schema::hasTable('enrollments')) {
            return;
        }

        foreach (['enrollment_push', 'enrollment_revocation'] as $entityType) {
            $this->backfillEnrollmentRows($entityType);
        }
    }

    /**
     * A backfill has nothing to undo: the rows it could not place are still
     * null, and the rows it placed were already theirs.
     */
    public function down(): void
    {
        //
    }

    /**
     * Stamp one entity type's unplaced rows from the enrolment they act on.
     *
     * Chunked by id and read in PHP: `payload` is JSON text, and extracting a
     * key from it in SQL is a different expression on SQLite and Postgres, and
     * one that raises on malformed text. The branch lookup is one query per
     * chunk, and the writes are one per branch per chunk rather than one per
     * row: a per-row loop measured 125s for 100k rows on Postgres against ~2s
     * for this shape, all of it round trips.
     */
    private function backfillEnrollmentRows(string $entityType): void
    {
        DB::table('outbox')
            ->where('entity_type', $entityType)
            ->whereNull('branch_id')
            ->orderBy('id')
            ->chunkById(self::CHUNK, function ($rows): void {
                /** @var array<int, int> $enrollmentIds outbox id => enrolment id */
                $enrollmentIds = [];

                foreach ($rows as $row) {
                    /** @var array<string, mixed>|null $payload */
                    $payload = json_decode((string) ($row->payload ?? ''), true);
                    $named = is_array($payload) ? ($payload['enrollment_id'] ?? null) : null;

                    $enrollmentIds[(int) $row->id] = is_numeric($named)
                        ? (int) $named
                        : (int) $row->entity_id;
                }

                $ids = array_values(array_unique(array_filter($enrollmentIds)));

                if ($ids === []) {
                    return;
                }

                /** @var array<int, int|string> $branches */
                $branches = DB::table('enrollments')
                    ->whereIn('id', $ids)
                    ->pluck('branch_id', 'id')
                    ->all();

                /** @var array<int, list<int>> $idsByBranch */
                $idsByBranch = [];

                foreach ($enrollmentIds as $rowId => $enrollmentId) {
                    $branchId = $branches[$enrollmentId] ?? null;

                    if ($branchId !== null) {
                        $idsByBranch[(int) $branchId][] = $rowId;
                    }
                }

                foreach ($idsByBranch as $branchId => $rowIds) {
                    foreach (array_chunk($rowIds, self::IDS_PER_UPDATE) as $batch) {
                        DB::table('outbox')
                            ->whereIn('id', $batch)
                            ->update(['branch_id' => $branchId]);
                    }
                }
            });
    }
};
