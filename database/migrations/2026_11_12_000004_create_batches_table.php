<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A batch is one scheduled run of a course at a branch (DATA_MODEL.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->foreignId('branch_id')->constrained('plt_branches')->restrictOnDelete();

            $table->string('code', 30);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->unsignedSmallInteger('capacity')->default(0);
            $table->string('mode', 20)->default('physical');
            $table->foreignId('instructor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('room', 60)->nullable();
            $table->string('status', 20)->default('planned');

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['branch_id', 'code'], 'batches_branch_code_idx_unique');
            $table->index(['course_id', 'status']);
            $table->index(['branch_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batches');
    }
};
