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
            // Dismissing a dead job moves it out of `dead` so it leaves the
            // Integration Issues screen and is never claimed again, while the
            // decision and its reason stay on the record.
            $table->timestamp('dismissed_at')->nullable();
            $table->text('dismiss_reason')->nullable();
            $table->foreignId('dismissed_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('outbox', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('dismissed_by');
            $table->dropColumn(['dismissed_at', 'dismiss_reason']);
        });
    }
};
