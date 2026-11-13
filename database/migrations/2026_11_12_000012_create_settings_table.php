<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Institutional values that must change without a deploy (DATA_MODEL.md §3.1).
 *
 * A row with `branch_id` null is the institute default; a row with a branch is
 * that branch's override. Values are JSON so a setting may be a scalar or a
 * structure without a schema change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100);
            $table->json('value')->nullable();
            $table->foreignId('branch_id')->nullable()->constrained('plt_branches')->cascadeOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['key', 'branch_id']);
        });

        // One value per key per scope. Written as an expression index because a
        // plain unique index would allow several institute defaults: in SQL,
        // NULL is never equal to NULL.
        DB::statement(
            'CREATE UNIQUE INDEX settings_key_scope_unique ON settings (key, (COALESCE(branch_id, 0)))',
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
