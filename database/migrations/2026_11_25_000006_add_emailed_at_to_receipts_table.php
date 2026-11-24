<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the student has been emailed the receipt.
 *
 * The service claims this in a single statement before sending inline, so a
 * second call at the same moment finds it taken, and a send that throws clears
 * it so the retried job delivers after all.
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
