<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Actions;

use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Models\Offer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The applicant's answer to an offer (FR-ADM-06).
 *
 * The offer and the application are both locked, because accepting is what keeps
 * a seat reserved and the expiry job is clearing those same rows. Every refusal
 * is a validation error rather than a silent no-op: an applicant who clicks
 * "Accept" seconds after the deadline must be told the offer expired, not left
 * believing it went through.
 *
 * Accepting keeps `seat_held` true — the seat is still spoken for — and
 * conversion later replaces it with an enrollment. Declining releases it at once.
 */
final class RespondToOfferAction
{
    /** @throws ValidationException when the offer was already answered or has expired */
    public function accept(Offer $offer): Offer
    {
        return $this->respond($offer, accept: true);
    }

    /** @throws ValidationException when the offer was already answered or has expired */
    public function decline(Offer $offer): Offer
    {
        return $this->respond($offer, accept: false);
    }

    private function respond(Offer $offer, bool $accept): Offer
    {
        return DB::transaction(function () use ($offer, $accept): Offer {
            /** @var Offer $locked */
            $locked = Offer::query()
                ->whereKey($offer->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isAccepted() || $locked->isDeclined()) {
                throw ValidationException::withMessages([
                    'offer' => __('admissions.offer.already_answered'),
                ]);
            }

            if (! $locked->seat_held || $locked->expires_at->isPast()) {
                throw ValidationException::withMessages([
                    'offer' => __('admissions.offer.expired'),
                ]);
            }

            /** @var Application $application */
            $application = Application::query()
                ->whereKey($locked->application_id)
                ->lockForUpdate()
                ->firstOrFail();

            // The application can already have moved on — the expiry job runs on
            // its own schedule — and an old offer must not reopen it.
            if ($application->status !== ApplicationStatus::OfferIssued) {
                throw ValidationException::withMessages([
                    'offer' => __('admissions.offer.expired'),
                ]);
            }

            $locked->forceFill($accept
                ? ['accepted_at' => now()]
                : ['declined_at' => now(), 'seat_held' => false])->save();

            $application->forceFill([
                'status' => $accept ? ApplicationStatus::Accepted : ApplicationStatus::Declined,
            ])->save();

            return $locked;
        });
    }
}
