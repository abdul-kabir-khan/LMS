<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Moodle user ⇄ IMS student mapping (DATA_MODEL.md §3.6, API_AND_INTEGRATION.md §3.3).
 *
 * The mapping is what turns `enrollments.student_id` into the Moodle `userid`
 * that `enrol_manual_enrol_users` / `enrol_manual_unenrol_users` need. Until the
 * table existed the outbox handlers had nowhere to look, so every enrollment
 * row failed; the model, the provisioning service and the docs all assumed it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lrn_user_mappings', function (Blueprint $table): void {
            $table->id();

            // Moodle's own user id, as `core_user_create_users` returns it.
            $table->unsignedBigInteger('moodle_user_id')->unique();

            // The IMS student behind that Moodle account. Nullable while a
            // provisioned Moodle user has not been matched to a student yet;
            // unique so the reverse lookup cannot be ambiguous.
            $table->foreignId('ims_student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->unique('ims_student_id');

            $table->foreignId('branch_id')->nullable()->constrained('plt_branches')->nullOnDelete();
            $table->string('sync_status', 20)->default('pending');
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lrn_user_mappings');
    }
};
