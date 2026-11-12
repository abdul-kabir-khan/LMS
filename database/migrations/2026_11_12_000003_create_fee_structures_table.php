<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fee structures are versioned, never edited in place: invoices will reference
 * the version they were raised against (DATA_MODEL.md, ADR-013).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fee_structures', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('total_paisa');
            $table->json('components')->nullable();
            $table->date('effective_from');
            $table->timestamps();

            $table->unique(['course_id', 'version']);
            $table->index('effective_from');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_structures');
    }
};
