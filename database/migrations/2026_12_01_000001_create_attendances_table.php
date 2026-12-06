<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table): void {
            $table->id();
            $table->morphs('attendable');
            $table->foreignId('session_id')->constrained('timetable_sessions')->onDelete('cascade');
            $table->boolean('present')->default(false);
            $table->timestamp('checked_in_at')->nullable();
            $table->string('qr_token')->nullable();
            $table->timestamp('qr_expires_at')->nullable();
            $table->timestamps();

            $table->index(['attendable_type', 'attendable_id', 'session_id']);
            $table->unique('qr_token');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
