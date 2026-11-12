<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plt_audit_logs', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            $table->string('action', 100);
            $table->string('entity_type', 120);
            $table->string('entity_id', 64)->nullable();
            $table->foreignId('branch_id')->nullable()->constrained('plt_branches')->nullOnDelete();

            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();

            $table->string('request_id', 64)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['entity_type', 'entity_id']);
            $table->index(['actor_id', 'created_at']);
            $table->index(['action', 'created_at']);
            $table->index(['request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plt_audit_logs');
    }
};
