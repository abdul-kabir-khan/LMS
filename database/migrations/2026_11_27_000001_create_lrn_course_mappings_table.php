<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IMS course ⇄ Moodle course mapping (DATA_MODEL.md §3.6).

 * The mapping is claimed per fee structure, so the Moodle course an enrolment
 * belongs to follows the price version that enrolment was sold at. Without it
 * an enrolment has no Moodle course to be pushed to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lrn_course_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained('plt_branches')->restrictOnDelete();
            $table->foreignId('ims_fee_structure_id')->constrained('fee_structures')->cascadeOnDelete();

            // Moodle's numeric course id, as a string: stored as sent, null
            // until the claim names a course.
            $table->string('moodle_course_id')->nullable();
            $table->string('moodle_category_code', 100)->nullable();
            $table->string('sync_status', 20)->default('pending');
            $table->string('reason', 255)->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamps();

            $table->unique(['branch_id', 'ims_fee_structure_id'], 'lrn_course_mappings_branch_ims_course_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lrn_course_mappings');
    }
};
