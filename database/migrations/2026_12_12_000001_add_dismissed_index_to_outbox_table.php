<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('outbox', function (Blueprint $table): void {
            // The dismissed tab reads `state = 'dismissed'` ordered by
            // `dismissed_at`, the same shape `outbox_issue_index` serves for the
            // dead list; without it that read filters and then sorts.
            $table->index(['state', 'dismissed_at'], 'outbox_dismissed_index');
        });
    }

    public function down(): void
    {
        Schema::table('outbox', function (Blueprint $table): void {
            $table->dropIndex('outbox_dismissed_index');
        });
    }
};
