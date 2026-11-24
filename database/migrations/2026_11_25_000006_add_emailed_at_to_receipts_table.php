<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the student has been emailed the receipt.
 *
 * Delivery runs outside the receipt transaction, so a send that fails leaves
 * this null and the retried job sends again. Once set, a repeat call issues
 * nothing new and emails nothing new.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table): void {
            $table->timestamp('emailed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('receipts', function (Blueprint $table): void {
            $table->dropColumn('emailed_at');
        });
    }
};
