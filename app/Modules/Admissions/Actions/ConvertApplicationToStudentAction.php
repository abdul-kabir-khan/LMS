<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Actions;

use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Services\EnrollmentService;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Models\Offer;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns an accepted offer into a student and their first enrollment
 * (ROADMAP Phase 3, FR-ADM-07).
 *
 * Three things make this more than two inserts:
 *
 * 1. It is idempotent. The application row is locked, then an existing
 *    enrollment for that application is returned unchanged, so rerunning a
 *    conversion — a retried job, an impatient click — never admits the same
 *    person twice. The unique index on `enrollments.application_id` is the
 *    backstop if two requests arrive together.
 * 2. It only converts an answer the applicant actually gave: an offer that was
 *    accepted. An approval on its own admits nobody.
 * 3. The seat and the price are taken by EnrollmentService, against the same
 *    locked batch row every other enrollment uses, so a last seat cannot be sold
 *    twice and the fee-structure version in force is recorded on the row.
 *
 * The student is a real Student record linked to the applicant's user account.
 * One person can hold one student record per branch; a second course reuses it.
 */
final class ConvertApplicationToStudentAction
{
    /**
     * @throws ValidationException when the application has no accepted offer, or
     *                             the batch no longer has a seat
     */
    public function handle(Application $application): Enrollment
    {
        return DB::transaction(function () use ($application): Enrollment {
            /** @var Application $locked */
            $locked = Application::query()
                ->whereKey($application->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            /** @var Enrollment|null $existing */
            $existing = Enrollment::withoutBranchScope(
                // @allow-cross-branch: the application id is the identity being checked
                fn (): ?Enrollment => Enrollment::query()
                    ->where('application_id', $locked->getKey())
                    ->first(),
            );

            if ($existing !== null) {
                return $existing;
            }

            if (! in_array($locked->status, [ApplicationStatus::Accepted, ApplicationStatus::Converted], true)) {
                throw ValidationException::withMessages([
                    'application' => __('admissions.conversion.not_accepted'),
                ]);
            }

            /** @var Offer|null $offer */
            $offer = Offer::query()
                ->where('application_id', $locked->getKey())
                ->first();

            if ($offer === null || ! $offer->isAccepted()) {
                throw ValidationException::withMessages([
                    'application' => __('admissions.conversion.offer_missing'),
                ]);
            }

            /** @var Batch $batch */
            $batch = Batch::withoutBranchScope(
                // @allow-cross-branch: the batch is read by key; the branch was already agreed by the offer
                fn (): Batch => Batch::query()
                    ->whereKey($offer->batch_id)
                    ->firstOrFail(),
            );

            $enrollment = app(EnrollmentService::class)->enroll(
                $this->studentFor($locked),
                $batch,
                application: $locked,
            );

            // The enrollment now occupies the seat the offer was holding. Keeping
            // both would count the same person twice against capacity.
            $offer->forceFill(['seat_held' => false])->save();

            $locked->forceFill(['status' => ApplicationStatus::Converted])->save();

            return $enrollment;
        });
    }

    /**
     * The applicant's student record, created from their profile the first time
     * and found again on every later conversion.
     */
    private function studentFor(Application $application): Student
    {
        /** @var Student|null $existing */
        $existing = Student::withoutBranchScope(
            // @allow-cross-branch: the pair (user, branch) is the student's identity
            fn (): ?Student => Student::query()
                ->where('user_id', $application->applicant_user_id)
                ->where('branch_id', $application->branch_id)
                ->first(),
        );

        if ($existing !== null) {
            return $existing;
        }

        $profile = $application->applicantProfile;
        $user = $application->applicant;

        $first = $profile?->first_name;
        $last = $profile?->last_name;

        if ($first === null) {
            $parts = preg_split('/\s+/', trim((string) $user?->name)) ?: [];
            [$first, $last] = array_pad($parts, 2, '');
        }

        return Student::query()->create([
            'branch_id' => $application->branch_id,
            'user_id' => $application->applicant_user_id,
            'student_no' => null,
            'first_name' => (string) $first,
            'last_name' => (string) $last,
            'dob' => $profile?->dob,
            'gender' => $profile?->gender,
            'phone' => $profile?->phone,
            'email' => $user?->email,
            'cnic' => $profile?->cnic,
            'address' => $profile?->address,
            'status' => StudentStatus::Active,
            'admitted_at' => now()->toDateString(),
        ]);
    }
}
