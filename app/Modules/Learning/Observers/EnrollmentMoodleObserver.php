<?php

declare(strict_types=1);

namespace App\Modules\Learning\Observers;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Services\LearningService;

/**
 * Moodle access follows the roster.
 *
 * The panel edits an enrolment's status directly, so a service call is not what
 * every change passes through — this hook is. A new active enrolment gains its
 * course access; a withdrawn or cancelled one loses it. A completed enrolment
 * keeps it. Both directions only queue outbox rows (ADR-008).
 */
final class EnrollmentMoodleObserver
{
    /**
     * Queue the push into the mapped course.
     *
     * An unmapped course queues nothing: `pushEnrolledStudent` resolves the
     * Moodle course from the mapping, so the claim is a later staff action rather
     * than a dead job nobody can satisfy.
     */
    public function created(Enrollment $enrollment): void
    {
        if ($enrollment->status !== EnrollmentStatus::Active) {
            return;
        }

        app(LearningService::class)->pushEnrolledStudent($enrollment);
    }

    public function updated(Enrollment $enrollment): void
    {
        if (! $enrollment->wasChanged('status')) {
            return;
        }

        if ($enrollment->status === EnrollmentStatus::Active) {
            app(LearningService::class)->pushEnrolledStudent($enrollment);

            return;
        }

        if (! in_array($enrollment->status, [EnrollmentStatus::Withdrawn, EnrollmentStatus::Cancelled], true)) {
            return;
        }

        app(LearningService::class)->revokeEnrolledStudent($enrollment);
    }
}
