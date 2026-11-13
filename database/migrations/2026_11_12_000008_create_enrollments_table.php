<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An enrollment is one student sitting one batch (DATA_MODEL.md §3.4).
 *
 * The LMS columns are references plus a sync timestamp, never a second
 * authoritative copy of learning data. No soft deletes: an enrollment leaves by
 * moving to `withdrawn`/`cancelled`, so attendance and fee history keep a parent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('plt_branches')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('batch_id')->constrained('batches')->restrictOnDelete();

            $table->date('enrolled_at');
            $table->string('status', 20)->default('active');

            $table->unsignedBigInteger('lms_enrollment_id')->nullable();
            $table->unsignedBigInteger('lms_user_id')->nullable();
            $table->timestampTz('lms_synced_at')->nullable();

            $table->timestamps();

            // One student cannot sit the same batch twice.
            $table->unique(['student_id', 'batch_id']);
            $table->index(['batch_id', 'status']);
            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enrollments');
    }
};
