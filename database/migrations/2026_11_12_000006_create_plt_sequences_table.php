<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monotonic counters for human-readable identifiers (DATA_MODEL.md §3.1).
 *
 * Values are allocated inside a transaction so two concurrent student
 * creations can never share a number.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plt_sequences', function (Blueprint $table): void {
            $table->id();
            $table->string('key', 100)->unique();
            $table->unsignedBigInteger('next_value')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plt_sequences');
    }
};
