<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Students are branch-scoped people, identified by a branch-unique student
 * number (DATA_MODEL.md §3.3). Soft deletes are allowed here: a student record
 * is institutional history, not a row to erase.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('plt_branches')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('student_no', 30);
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->date('dob')->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('cnic', 20)->nullable();
            $table->text('address')->nullable();

            $table->string('status', 20)->default('active');
            $table->date('admitted_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['branch_id', 'student_no'], 'students_branch_student_no_idx_unique');
            $table->index(['branch_id', 'status']);
            $table->index(['last_name', 'first_name']);
            $table->index('phone');
            $table->index('cnic');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('students');
    }
};
