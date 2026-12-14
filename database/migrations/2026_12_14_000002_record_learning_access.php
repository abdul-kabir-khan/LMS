<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->unsignedBigInteger('learning_course_id')->nullable()->index();
            $table->boolean('learning_suspended')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('enrollments', function (Blueprint $table): void {
            $table->dropIndex(['learning_course_id']);
            $table->dropColumn(['learning_course_id', 'learning_suspended']);
        });
    }
};
