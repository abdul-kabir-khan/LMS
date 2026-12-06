<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Give every outbox row a branch.
     *
     * The table had none, so the Integration Issues screen listed every branch's
     * failed work behind one permission — and those rows carry student
     * identifiers in their payload. Staff on the screen could read, re-drive or
     * dismiss another branch's jobs.
     *
     * The column is nullable because rows written before this migration (and by
     * institute-level actors) have no branch; those belong to the institute and
     * only institute-level roles see them.
     */
    public function up(): void
    {
        Schema::table('outbox', function (Blueprint $table): void {
            $table->foreignId('branch_id')
                ->nullable()
                ->after('entity_type')
                ->constrained('plt_branches')
                ->nullOnDelete();

            // The screen filters dead rows by branch, so the index leads with it.
            // Compound index eliminates the Sort step for
            // WHERE state = 'dead' AND branch_id = ? ORDER BY dead_at DESC.
            // The former (branch_id, state) index is redundant because the
            // compound index (branch_id, state, dead_at) covers the same queries
            // and additionally provides dead_at ordering for free.
            $table->index(['branch_id', 'state', 'dead_at'], 'outbox_branch_dead_at_index');
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::table('outbox', function (Blueprint $table): void {
            $table->dropIndex('outbox_branch_dead_at_index');
            $table->dropConstrainedForeignId('branch_id');
        });
    }

    /** Stamp existing rows from the record they act on.
     *
     * The product's only producers write enrolment work, and an enrolment always
     * knows its branch, so the rows a worker is still retrying can be placed
     * without guessing. Anything unknown stays null (institute-owned) rather
     * than being handed to an arbitrary branch.
     */
    private function backfill(): void
    {
        if (! Schema::hasTable('enrollments')) {
            return;
        }

        foreach (['enrollment_push', 'enrollment_revocation'] as $entityType) {
            DB::table('outbox')
                ->where('entity_type', $entityType)
                ->whereNull('branch_id')
                ->orderBy('id')
                ->chunkById(500, function ($rows): void {
                    /** @var array<int, int|string> $branches */
                    $branches = DB::table('enrollments')
                        ->whereIn('id', $rows->pluck('entity_id')->all())
                        ->pluck('branch_id', 'id')
                        ->all();

                    foreach ($rows as $row) {
                        $branchId = $branches[$row->entity_id] ?? null;

                        if ($branchId !== null) {
                            DB::table('outbox')
                                ->where('id', $row->id)
                                ->update(['branch_id' => $branchId]);
                        }
                    }
                });
        }
    }
};
