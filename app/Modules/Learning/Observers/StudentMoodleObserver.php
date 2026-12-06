<?php

declare(strict_types=1);

namespace App\Modules\Learning\Observers;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Services\LearningService;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;

/**
 * A student who leaves the institute loses Moodle access with them
 * (DECISIONS.md: deactivation also suspends the Moodle account).
 *
 * Suspension is a student-level status, so the revocations are queued from the
 * student record rather than from each enrolment: `active` → `on_hold` keeps
 * access, `withdrawn` and `dismissed` do not.
 */
final class StudentMoodleObserver
{
    public function updated(Student $student): void
    {
        if (! $student->wasChanged('status')) {
            return;
        }

        if (! in_array($student->status, [StudentStatus::Withdrawn, StudentStatus::Dismissed], true)) {
            return;
        }

        $learning = app(LearningService::class);

        $student->enrollments()
            ->where('status', EnrollmentStatus::Active->value)
            ->each(fn (Enrollment $enrollment): bool => $learning->revokeEnrolledStudent($enrollment));
    }
}
