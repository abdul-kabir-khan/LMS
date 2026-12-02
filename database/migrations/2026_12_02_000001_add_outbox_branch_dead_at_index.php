<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Add a compound index (branch_id, state, dead_at) that eliminates the
     * Sort step for the branch-scoped dead-row listing query:
     *   WHERE state = 'dead' AND branch_id = ? ORDER BY dead_at DESC
     *
     * This replaces the existing (branch_id, state) index so the planner can
     * satisfy the ORDER BY directly from the index scan.
     */
    public function up(): void
    {
        Schema::table('outbox', function (Blueprint $table): void {
            $table->index(['branch_id', 'state', 'dead_at'], 'outbox_branch_dead_at_index');
            $table->dropIndex('outbox_branch_issue_index');
        });
    }

    public function down(): void
    {
        Schema::table('outbox', function (Blueprint $table): void {
            $table->index(['branch_id', 'state'], 'outbox_branch_issue_index');
            $table->dropIndex('outbox_branch_dead_at_index');
        });
    }
};