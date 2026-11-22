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

        // A gateway payment is still a payment, so the method set grows by one.
        Schema::table('payments', function (Blueprint $table): void {
            $table->enum('method', ['cash', 'bank', 'gateway'])->default('cash')->change();
        });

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

        Schema::table('payments', function (Blueprint $table): void {
            $table->enum('method', ['cash', 'bank'])->default('cash')->change();
            $table->dropUnique(['gateway_txn_id']);
            $table->dropColumn('gateway_txn_id');
        });
    }
};
