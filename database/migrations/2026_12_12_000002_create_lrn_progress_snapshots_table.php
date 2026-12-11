<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily learning-progress snapshots (DATA_MODEL.md §3.6, ROADMAP Phase 5).
 *
 * Moodle cannot answer "how engaged was this student last month": it reports
 * only the current state. The pull stores one row per enrolment per day, so
 * trends are answerable without querying Moodle at all.
 *
 * `captured_at` is the day's start, not the run's exact time, and the pair
 * (enrollment_id, captured_at) is unique: a manual refresh on the same day
 * updates that day's row instead of adding a second reading of the same state
 * (API_AND_INTEGRATION.md §3.5, "last-write-wins snapshot").
 *
 * Completion columns are nullable on purpose. A course with completion tracking
 * off reports nothing (docs §3.4); storing 0 would claim the student has done
 * no work, which is a different and untrue statement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lrn_progress_snapshots', function (Blueprint $table): void {
            $table->id();

            // The enrolment is the subject. Removing it removes its history:
            // a snapshot of a seat that no longer exists names nothing.
            $table->foreignId('enrollment_id')->constrained('enrollments')->cascadeOnDelete();

            $table->unsignedTinyInteger('completion_percent')->nullable();
            $table->unsignedInteger('activities_completed')->nullable();
            $table->unsignedInteger('activities_total')->nullable();

            // A course grade in Moodle's own scale (points or percent), never
            // money: no Money value object belongs here.
            $table->decimal('course_grade', 8, 2)->nullable();

            $table->timestamp('last_access_at')->nullable();
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->unique(['enrollment_id', 'captured_at'], 'lrn_progress_snapshots_enrollment_day_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lrn_progress_snapshots');
    }
};
