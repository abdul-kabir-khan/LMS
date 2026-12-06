<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('entity_type')->index();
            $table->unsignedInteger('entity_id')->index();
            $table->string('action'); // create, update, delete, sync_pull, sync_push
            $table->text('payload')->nullable();
            // pending, processing, succeeded, retrying, dead, dismissed. `failed`
            // was an older worker's state for a retry with attempts left; the
            // hardening migration moves those rows to `retrying`.
            $table->string('state')->default('pending');
            $table->string('idempotency_key')->nullable();
            $table->unsignedInteger('retry_count')->default(0);
            $table->timestamp('claim_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('dead_at')->nullable();
            $table->timestamps();

            $table->index(['entity_type', 'entity_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox');
    }
};
