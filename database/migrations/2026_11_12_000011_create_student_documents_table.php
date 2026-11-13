<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A student document is a typed reference to an uploaded file, with an optional
 * expiry and the staff member who verified it (DATA_MODEL.md §3.3).
 *
 * Documents are kept for the life of the student record, so this table has no
 * soft deletes: the row and its file are removed together by the service.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('file_id')->constrained('files')->restrictOnDelete();

            $table->string('document_type', 30);
            $table->date('expires_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index(['student_id', 'document_type']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_documents');
    }
};
