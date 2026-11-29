<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Everything the drain needs to be operable rather than merely correct.
 *
 * The table was written for a worker that retried once a minute, so it had no
 * way to say "this row is not ready yet" (`next_attempt_at`), no way to say why
 * it died (`last_error`), and nothing to order urgent work ahead of a backfill
 * (`priority`). It also indexed the columns nobody queried and left
 * `idempotency_key` nullable and non-unique, so replay safety rested entirely on
 * producers remembering to build a key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbox', function (Blueprint $table): void {
            $table->unsignedSmallInteger('priority')->default(0)->after('action');
            $table->timestamp('next_attempt_at')->nullable()->after('claim_at');
            $table->text('last_error')->nullable()->after('failed_at');
        });

        // Rows written before the key was required hold null. The unique index
        // below cannot be created over nulls, and a null would also mean "never
        // deduplicated", so each gets a key derived from its own id.
        DB::table('outbox')
            ->whereNull('idempotency_key')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('outbox')->where('id', $row->id)->update([
                        'idempotency_key' => 'legacy:'.$row->id,
                    ]);
                }
            });

        // Nothing enforced uniqueness before this migration, so live data can
        // already hold the same key several times (a producer that ran twice, a
        // replayed listener). The unique index below cannot be created over
        // those rows, and deleting them would throw away work or the evidence
        // of a failure, so each duplicate keeps its row and gets a key of its
        // own.
        $this->makeIdempotencyKeysUnique();

        // `failed` was the previous worker's state for an attempt that had
        // attempts left. Nothing writes it any more and the claim no longer
        // reads it, so leaving those rows there strands work that is still
        // deliverable.
        DB::table('outbox')
            ->where('state', 'failed')
            ->update(['state' => 'retrying', 'updated_at' => now()]);

        Schema::table('outbox', function (Blueprint $table): void {
            $table->string('idempotency_key')->nullable(false)->change();

            // A second enqueue of the same operation is the same work; without
            // this the database happily stores a duplicate and a replay becomes
            // a second external delivery.
            $table->unique('idempotency_key');

            // The three paths the drain actually uses: the claim (state then
            // claim order), the stale sweep and the issues screen. The claim's
            // readiness filter is deliberately not indexed: it is a predicate
            // over the two claimable states, which `outbox_claim_index` already
            // narrows to a handful of rows.
            $table->index(['state', 'priority', 'created_at'], 'outbox_claim_index');
            $table->index(['state', 'claim_at'], 'outbox_stale_scan_index');
            $table->index(['state', 'dead_at'], 'outbox_issue_index');
        });
    }

    /**
     * Give every row its own idempotency key before the column is made unique.
     *
     * The survivor of a collision is the row that still has work to do — a
     * claimable or in-flight row — because that is the delivery the key was
     * meant to protect; otherwise it is the original (lowest id). The rows that
     * lose keep everything else, are stamped with why, and get `duplicate:{id}`,
     * which is unique by construction and cannot collide with a real key.
     */
    private function makeIdempotencyKeysUnique(): void
    {
        $duplicatedKeys = DB::table('outbox')
            ->whereNotNull('idempotency_key')
            ->groupBy('idempotency_key')
            ->havingRaw('count(*) > 1')
            ->pluck('idempotency_key');

        foreach ($duplicatedKeys as $key) {
            $rows = DB::table('outbox')
                ->select(['id', 'state', 'last_error'])
                ->where('idempotency_key', (string) $key)
                ->orderBy('id')
                ->get();

            $survivor = $rows->firstWhere(
                static fn (object $row): bool => in_array($row->state, ['pending', 'retrying', 'processing'], true),
            ) ?? $rows->first();

            foreach ($rows as $row) {
                if ($row->id === $survivor->id) {
                    continue;
                }

                $note = 'Its idempotency key ['.$key.'] was already used by outbox row #'.$survivor->id
                    .'; this row was given its own key so the column could be made unique.';

                DB::table('outbox')->where('id', $row->id)->update([
                    'idempotency_key' => 'duplicate:'.$row->id,
                    'last_error' => $row->last_error === null ? $note : $row->last_error.' | '.$note,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('outbox', function (Blueprint $table): void {
            $table->dropUnique(['idempotency_key']);
            $table->dropIndex('outbox_claim_index');
            $table->dropIndex('outbox_stale_scan_index');
            $table->dropIndex('outbox_issue_index');
        });

        Schema::table('outbox', function (Blueprint $table): void {
            $table->string('idempotency_key')->nullable()->change();
            $table->dropColumn(['priority', 'next_attempt_at', 'last_error']);
        });
    }
};
