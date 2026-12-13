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
        $enrollments = $student->enrollments()->where('status', EnrollmentStatus::Active->value);

        // The staff reinstatement on the student form: the account is unblocked
        // and the seats that were removed come back, in that order, so the push
        // that follows has a `userid` to send.
        if (
            $student->status === StudentStatus::Active
            && in_array($this->previousStatus($student), [StudentStatus::Withdrawn, StudentStatus::Dismissed], true)
        ) {
            $learning->restoreMoodleUser($student);

            // Block bodies on purpose: `each()` stops at a `false`, and a
            // sibling enrolment with no mapped course returns one.
            $enrollments->each(function (Enrollment $enrollment) use ($learning): void {
                $learning->pushEnrolledStudent($enrollment);
            });

            return;
        }

        if (! in_array($student->status, [StudentStatus::Withdrawn, StudentStatus::Dismissed], true)) {
            return;
        }

        // Unenrolment alone still leaves the account able to sign in and open
        // the dashboard, so the account itself is blocked as well (docs §3.4:
        // both halves make a full block).
        $learning->suspendMoodleUser($student);

        $enrollments->each(function (Enrollment $enrollment) use ($learning): void {
            $learning->revokeEnrolledStudent($enrollment);
        });
    }

    /** The status this save replaced, read raw so the enum cast cannot hide it. */
    private function previousStatus(Student $student): ?StudentStatus
    {
        return StudentStatus::tryFrom((string) $student->getRawOriginal('status'));
    }
}
