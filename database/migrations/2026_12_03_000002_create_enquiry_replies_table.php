<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration
{
    /** reply records for enquiries (FR-WEB-05). */
    public function up(): void
    {
        Schema::create('enquiry_replies', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enquiry_id')
                ->constrained('enquiries')
                ->onDelete('cascade');
            $table->foreignId('branch_id')
                ->nullable()
                ->constrained('plt_branches')
                ->nullOnDelete();
            $table->string('author_name');
            $table->string('author_email');
            $table->text('message');
            $table->timestamps();

            $table->index('enquiry_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enquiry_replies');
    }
};
