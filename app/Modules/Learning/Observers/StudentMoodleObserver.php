<?php

declare(strict_types=1);

namespace App\Modules\Learning\Observers;

use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Learning\Models\LrnUserMapping;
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
 *
 * The same record is the producer for the Moodle account's own fields: a
 * corrected name or email has to reach Moodle, or the student signs in and sees
 * the old one. Only a student who already has an account is queued — a push
 * provisions a student who has none when their first enrolment arrives.
 */
final class StudentMoodleObserver
{
    public function updated(Student $student): void
    {
        if (
            $student->wasChanged(['first_name', 'last_name', 'email'])
            && LrnUserMapping::byImsStudentId((int) $student->id) !== null
        ) {
            app(LearningService::class)->provisionStudent($student);
        }

        if (! $student->wasChanged('status')) {
            return;
        }

        $learning = app(LearningService::class);

        // A record that leaves `withdrawn` or `dismissed` for `active` may sign
        // in again, so the suspension is cleared. That move is the staff
        // reinstatement on the student form.
        if (
            $student->status === StudentStatus::Active
            && in_array($this->previousStatus($student), [StudentStatus::Withdrawn, StudentStatus::Dismissed], true)
        ) {
            $learning->restoreMoodleUser($student);
        }

        if (! in_array($student->status, [StudentStatus::Withdrawn, StudentStatus::Dismissed], true)) {
            return;
        }

        // Unenrolment alone still leaves the account able to sign in and open
        // the dashboard, so the account itself is blocked as well (docs §3.4:
        // both halves make a full block).
        $learning->suspendMoodleUser($student);

        $student->enrollments()
            ->where('status', EnrollmentStatus::Active->value)
            ->each(fn (Enrollment $enrollment): bool => $learning->revokeEnrolledStudent($enrollment));
    }

    /** The status this save replaced, read raw so the enum cast cannot hide it. */
    private function previousStatus(Student $student): ?StudentStatus
    {
        return StudentStatus::tryFrom((string) $student->getRawOriginal('status'));
    }
}
