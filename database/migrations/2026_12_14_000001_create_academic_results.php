<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table): void {
            $table->boolean('independent_review')->default(false);
        });
        Schema::table('notification_deliveries', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('plt_branches')->restrictOnDelete();
            $table->string('batch_code')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->index(['user_id', 'branch_id', 'id']);
        });
        Schema::create('session_check_ins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('session_id')->constrained('timetable_sessions')->restrictOnDelete();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->timestamp('checked_in_at');
            $table->unique(['session_id', 'enrollment_id']);
        });
        Schema::create('exams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('batch_id')->constrained()->restrictOnDelete();
            $table->string('title', 120);
            $table->string('type', 40);
            $table->date('exam_date');
            $table->unsignedInteger('full_marks');
            $table->unsignedSmallInteger('weight_percent');
            $table->enum('status', ['draft', 'submitted', 'published'])->default('draft');
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('submitted_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['batch_id', 'title']);
        });
        Schema::create('exam_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained()->restrictOnDelete();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('score')->nullable();
            $table->boolean('absent');
            $table->foreignId('entered_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['exam_id', 'enrollment_id']);
        });
        Schema::create('published_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enrollment_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('basis_points');
            $table->string('grade', 8);
            $table->boolean('passed');
            $table->json('details');
            $table->json('boundaries');
            $table->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('certificates', function (Blueprint $table): void {
            $table->id();
            $table->uuid('serial')->unique();
            $table->foreignId('enrollment_id')->constrained()->restrictOnDelete();
            $table->foreignId('published_result_id')->constrained()->restrictOnDelete();
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('supersedes_id')->nullable()->unique()->constrained('certificates')->restrictOnDelete();
            $table->string('student_name');
            $table->string('course_name');
            $table->string('template_version', 20);
            $table->timestamp('issued_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('revoked_reason')->nullable();
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX certificates_active_enrollment ON certificates (enrollment_id) WHERE revoked_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
        Schema::dropIfExists('published_results');
        Schema::dropIfExists('exam_results');
        Schema::dropIfExists('exams');
        Schema::dropIfExists('session_check_ins');
        Schema::table('notification_deliveries', function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'branch_id', 'id']);
            $table->dropConstrainedForeignId('user_id');
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn(['batch_code', 'read_at']);
        });
        Schema::table('courses', function (Blueprint $table): void {
            $table->dropColumn('independent_review');
        });
    }
};
