<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Actions;

use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Models\Offer;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The applicant's answer to an offer.
 *
 * An offer has no status column: what it is comes from `seat_held`, `expires_at`
 * and the two response timestamps. The row is locked for the duration of the
 * write so an answer arriving at the same moment as the expiry job is a race
 * with one winner, not two silent writes.
 *
 * Accepting is also where the applicant becomes a student: conversion runs in
 * the same transaction, so an acceptance that cannot take its seat is rolled
 * back rather than leaving an answer with nothing behind it.
 */
final class RespondToOfferAction
{
    /**
     * @throws ValidationException when the offer has expired, was already
     *                             answered, or no longer holds a seat
     */
    public function accept(Offer $offer): Offer
    {
        return $this->respond($offer, function (Offer $locked): void {
            $locked->forceFill([
                'accepted_by' => $locked->application?->applicant_user_id,
                'accepted_at' => now(),
            ])->save();

            $application = $locked->application;

            $application?->forceFill(['status' => ApplicationStatus::Accepted])->save();

            if ($application !== null) {
                app(ConvertApplicationToStudentAction::class)->handle($application);
            }
        });
    }

    /**
     * @throws ValidationException when the offer has expired, was already
     *                             answered, or no longer holds a seat
     */
    public function decline(Offer $offer): Offer
    {
        return $this->respond($offer, function (Offer $locked): void {
            $locked->forceFill([
                'declined_by' => $locked->application?->applicant_user_id,
                'declined_at' => now(),
                'seat_held' => false,
                'released_at' => now(),
            ])->save();

            $locked->application?->forceFill(['status' => ApplicationStatus::Declined])->save();
        });
    }

    /**
     * @param  callable(Offer): void  $change
     *
     * @throws ValidationException
     */
    private function respond(Offer $offer, callable $change): Offer
    {
        return DB::transaction(function () use ($offer, $change): Offer {
            /** @var Offer $locked */
            $locked = Offer::query()
                ->whereKey($offer->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $this->canRespond($locked)) {
                throw ValidationException::withMessages([
                    'offer' => __('admissions.offer.cannot_respond'),
                ]);
            }

            $change($locked);

            return $locked->fresh();
        });
    }

    private function canRespond(Offer $offer): bool
    {
        return $offer->seat_held
            && $offer->expires_at->isFuture()
            && $offer->accepted_at === null
            && $offer->declined_at === null;
    }
}
