<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Actions;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\EnrollmentStatus;
use App\Modules\Academics\Models\Batch;
use App\Modules\Academics\Models\Enrollment;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Models\Offer;
use App\Modules\Admissions\Notifications\OfferIssuedNotification;
use App\Modules\Platform\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Issues an offer for an approved application (FR-ADM-06).
 *
 * Four things make this more than an insert:
 *
 * 1. Only an approved application earns an offer, and only one ever. The
 *    application row is locked first, so two officers clicking at once queue
 *    behind one check rather than both creating an offer row.
 * 2. The batch must be one this course runs in this branch, and still open for
 *    enrolments. An applicant is never offered a seat in another campus.
 * 3. Capacity counts active enrolments *and* seats already held by offers, so
 *    two offers cannot be made for the last seat. The batch row is locked while
 *    that is counted, which is the same lock an enrolment takes.
 * 4. The applicant is notified after the transaction commits, because an offer
 *    is a deadline they are expected to act on.
 */
final class IssueAdmissionOfferAction
{
    /**
     * @throws ValidationException when the application is not approved, the batch
     *                             does not fit it, or the batch has no seat left
     */
    public function handle(
        Application $application,
        Batch $batch,
        User $officer,
        ?CarbonInterface $expiresAt = null,
    ): Offer {
        $expiresAt ??= now()->addDays((int) config('institute.offer_expiry_days', 7));

        $offer = DB::transaction(function () use ($application, $batch, $officer, $expiresAt): Offer {
            /** @var Application $locked */
            $locked = Application::query()
                ->whereKey($application->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            /** @var Batch $lockedBatch */
            $lockedBatch = Batch::withoutBranchScope(
                // @allow-cross-branch: the batch is locked by key; its branch is compared below
                fn (): Batch => Batch::query()
                    ->whereKey($batch->getKey())
                    ->lockForUpdate()
                    ->firstOrFail(),
            );

            $this->assertOfferable($locked, $lockedBatch);

            /** @var Offer $offer */
            $offer = Offer::query()->create([
                'application_id' => $locked->getKey(),
                'batch_id' => $lockedBatch->getKey(),
                'issued_by' => $officer->getKey(),
                'issued_at' => now(),
                'expires_at' => $expiresAt,
                'seat_held' => true,
            ]);

            $locked->forceFill(['status' => ApplicationStatus::OfferIssued])->save();

            return $offer;
        });

        $application->applicant?->notify(new OfferIssuedNotification($offer));

        return $offer;
    }

    private function assertOfferable(Application $application, Batch $batch): void
    {
        if ($application->status !== ApplicationStatus::Approved) {
            throw ValidationException::withMessages([
                'application' => __('admissions.offer.not_approved'),
            ]);
        }

        if (Offer::query()->where('application_id', $application->getKey())->exists()) {
            throw ValidationException::withMessages([
                'application' => __('admissions.offer.already_offered'),
            ]);
        }

        if ((int) $batch->course_id !== (int) $application->course_id
            || (int) $batch->branch_id !== (int) $application->branch_id) {
            throw ValidationException::withMessages([
                'batch_id' => __('admissions.offer.wrong_batch'),
            ]);
        }

        if (! in_array($batch->status, [BatchStatus::Planned, BatchStatus::Active], true)) {
            throw ValidationException::withMessages([
                'batch_id' => __('admissions.offer.batch_closed'),
            ]);
        }

        // A capacity of zero means "no limit", matching Batch::remainingSeats().
        if ($batch->capacity > 0 && $this->seatsTaken($batch) >= $batch->capacity) {
            throw ValidationException::withMessages([
                'batch_id' => __('admissions.offer.batch_full'),
            ]);
        }
    }

    /**
     * Seats spoken for: the active enrolments plus the offers that are still
     * holding one. An offer that has run out of time holds nothing, even before
     * the expiry job has cleared its flag.
     */
    private function seatsTaken(Batch $batch): int
    {
        $enrolled = Enrollment::query()
            ->where('batch_id', $batch->getKey())
            ->where('status', EnrollmentStatus::Active)
            ->count();

        $held = Offer::query()
            ->where('batch_id', $batch->getKey())
            ->where('seat_held', true)
            ->where(function (Builder $query): void {
                $query->whereNotNull('accepted_at')->orWhere('expires_at', '>', now());
            })
            ->count();

        return $enrolled + $held;
    }
}
