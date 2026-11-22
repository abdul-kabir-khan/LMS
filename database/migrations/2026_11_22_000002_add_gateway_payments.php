<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Third money slice: gateway callbacks and the columns they write (ROADMAP Phase 4).
 *
 * A verified callback is stored as a `webhook_events` row before anything else
 * happens, keyed on the provider's transaction id, so a retried delivery is a
 * no-op (FR-FIN-06, ADR-013). Gateway payments carry that transaction id on the
 * payment itself as a second guard against double crediting.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            // Unique when present: the provider's own id is the idempotency key,
            // and an offline payment has none.
            $table->string('gateway_txn_id', 120)->nullable()->unique();
        });

        $this->widenMethodToIncludeGateway();

        Schema::create('webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 40);
            $table->string('event_id', 120)->nullable();
            $table->string('gateway_txn_id', 120)->nullable();
            $table->longText('payload');
            $table->enum('status', ['received', 'processed', 'ignored', 'invalid', 'failed'])->default('received');
            $table->string('failure_reason', 255)->nullable();
            $table->timestamp('received_at');
            $table->timestamps();

            // Duplicate deliveries for the same transaction cannot be stored twice.
            $table->unique(['provider', 'gateway_txn_id'], 'uq_webhook_gateway_txn');
            $table->index(['status', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');

        // The method set is left widened on purpose: narrowing it again would
        // reject any gateway payment still on record, and this rollback only has
        // to undo the column it added.
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropUnique(['gateway_txn_id']);
            $table->dropColumn('gateway_txn_id');
        });
    }

    /**
     * Add `gateway` to the payment method set.
     *
     * Postgres cannot put a CHECK inside ALTER COLUMN TYPE, which is exactly what
     * Laravel's enum(...)->change() compiles to, so the constraint is replaced on
     * its own there. SQLite has no constraint to alter: it rebuilds the table from
     * the column definition.
     */
    private function widenMethodToIncludeGateway(): void
    {
        $connection = Schema::getConnection();

        if ($connection->getDriverName() === 'pgsql') {
            $connection->statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_method_check');
            $connection->statement("ALTER TABLE payments ADD CONSTRAINT payments_method_check CHECK (method IN ('cash', 'bank', 'gateway'))");

            return;
        }

        Schema::table('payments', function (Blueprint $table): void {
            $table->enum('method', ['cash', 'bank', 'gateway'])->default('cash')->change();
        });
    }
};
