<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Applications and their documents (DATA_MODEL.md §3.2, ROADMAP Phase 3).
 *
 * An application names the course an applicant wants. The batch — the actual
 * intake — is chosen when an offer is made, so no intake table is needed here.
 * Documents are typed references into the shared `files` table, exactly like
 * student documents: the bytes are on a private disk and the row holds metadata.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('plt_branches')->restrictOnDelete();
            $table->foreignId('applicant_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();

            $table->string('status', 20)->default('draft');
            $table->string('source', 20)->default('web');
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('assigned_officer_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // The duplicate guard reads exactly this window: one applicant, one
            // course, the last 24 hours.
            $table->index(['applicant_user_id', 'course_id', 'created_at']);
            $table->index(['branch_id', 'status']);
        });

        Schema::create('application_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
            $table->foreignId('file_id')->constrained('files')->restrictOnDelete();

            $table->string('document_type', 30);
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // One file of each kind per application, so the reviewer's document
            // set cannot silently grow a second CNIC or transcript.
            $table->unique(['application_id', 'document_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_documents');
        Schema::dropIfExists('applications');
    }
};
