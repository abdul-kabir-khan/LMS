<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Jobs;

use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Models\Offer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class ExpireOffers implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Expire any offers whose deadline has passed and are still held.
     *
     * This job is dispatched per-offer in its own locked transaction. If an
     * applicant accepts at the same moment, the two transactions race, and the
     * winner is whichever commits first. The loser does not silently overwrite
     * the applicant's choice.
     */
    public function handle(): void
    {
        $cutoff = now();

        Offer::query()
            ->where('seat_held', true)
            ->where('expires_at', '<=', $cutoff)
            ->whereNull('accepted_at')
            ->whereNull('declined_at')
            ->chunkById(100, function ($offers): void {
                foreach ($offers as $offer) {
                    DB::transaction(function () use ($offer): void {
                        /** @var Offer $fresh */
                        $fresh = Offer::query()
                            ->whereKey($offer->getKey())
                            ->lockForUpdate()
                            ->firstOrFail();

                        if (! $fresh->seat_held || $fresh->expires_at->gt(now())) {
                            return;
                        }

                        $fresh->forceFill([
                            'seat_held' => false,
                            'released_at' => $fresh->expires_at,
                        ])->save();

                        // The application is closed with its unanswered offer, in
                        // the same transaction, so it can never point at a seat
                        // that is free or a deadline that has passed.
                        Application::query()
                            ->whereKey($fresh->application_id)
                            ->where('status', ApplicationStatus::OfferIssued)
                            ->lockForUpdate()
                            ->first()
                            ?->forceFill(['status' => ApplicationStatus::Expired])
                            ->save();
                    });
                }
            });
    }
}
