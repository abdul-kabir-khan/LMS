<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Timetable sessions are the unit attendance is recorded against
 * (DATA_MODEL.md, ADR-005), so their identity is (batch, sequence).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('timetable_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained('batches')->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->date('date');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->string('room', 60)->nullable();
            $table->string('mode', 20)->default('physical');
            $table->string('topic')->nullable();
            $table->string('status', 20)->default('scheduled');

            $table->timestamps();

            $table->unique(['batch_id', 'sequence']);
            $table->index(['batch_id', 'date']);
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_sessions');
    }
};
