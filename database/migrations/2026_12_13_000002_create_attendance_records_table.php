<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keep legacy polymorphic rows intact. They do not reliably identify an enrollment.
        Schema::create('attendance_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('plt_branches')->restrictOnDelete();
            $table->foreignId('session_id')->constrained('timetable_sessions')->restrictOnDelete();
            $table->foreignId('enrollment_id')->constrained('enrollments')->restrictOnDelete();
            $table->enum('status', ['present', 'absent', 'late', 'excused']);
            $table->string('source', 16)->default('manual');
            $table->foreignId('marked_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('marked_at');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['session_id', 'enrollment_id']);
            $table->index(['branch_id', 'enrollment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
    }
};
