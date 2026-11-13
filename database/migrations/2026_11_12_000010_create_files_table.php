<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uploaded files live in one platform table (DATA_MODEL.md §3.1). The row holds
 * the metadata and object key; the bytes are on a disk, never in the database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table): void {
            $table->id();
            $table->string('disk', 30)->default('local');
            $table->string('key')->unique();
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->string('checksum', 64);
            $table->string('visibility', 10)->default('private');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();

            $table->nullableMorphs('attachable');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('files');
    }
};
