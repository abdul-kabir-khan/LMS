<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Guardians are people, not attributes of a student (DATA_MODEL.md §3.3): one
 * guardian may be responsible for several siblings, so the contact details live
 * once and the link table carries the relationship to each student.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guardians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('plt_branches')->restrictOnDelete();

            $table->string('name', 150);
            $table->string('relationship', 30);
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('cnic', 20)->nullable();
            $table->string('occupation', 100)->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['branch_id', 'phone']);
            $table->index('cnic');
        });

        Schema::create('student_guardians', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->foreignId('guardian_id')->constrained('guardians')->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();

            // The same guardian is linked to a student once.
            $table->unique(['student_id', 'guardian_id']);
            $table->index(['student_id', 'is_primary']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_guardians');
        Schema::dropIfExists('guardians');
    }
};
