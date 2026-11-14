<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Courses are what a branch actually offers, so they carry `branch_id`
 * (DATA_MODEL.md). Codes and slugs are unique per branch: two campuses may run
 * "DIT-101" independently without colliding.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('program_id')->constrained('programs')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('plt_branches')->restrictOnDelete();

            $table->string('code', 30);
            $table->string('name');
            $table->string('slug');
            $table->string('level', 30)->nullable();
            $table->string('mode', 20)->default('physical');
            $table->unsignedSmallInteger('duration_weeks')->default(0);
            $table->unsignedSmallInteger('sessions_count')->default(0);
            $table->text('syllabus')->nullable();

            // Integer paisa is the only representation money may take (ADR-011).
            $table->unsignedBigInteger('fee_total_paisa')->default(0);

            $table->boolean('is_published')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['branch_id', 'code'], 'courses_branch_code_idx_unique');
            $table->unique(['branch_id', 'slug'], 'courses_branch_slug_idx_unique');
            $table->index(['program_id', 'is_published']);
            $table->index(['branch_id', 'is_published']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courses');
    }
};
