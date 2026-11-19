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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Runs out unanswered offers and releases their seats (FR-ADM-06).
 *
 * Scheduled every few minutes, so a deadline is enforced by the system rather
 * than by whoever notices the applicant never replied. Each offer is its own
 * transaction under a row lock: the applicant may be pressing "Accept" at the
 * same moment, and exactly one of the two must win.
 *
 * Nothing is emailed here. The applicant's status page reads the same rows, and
 * the deadline they were given is already the one shown on it.
 */
final class ExpireOffers implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function handle(): void
    {
        Offer::query()
            ->where('seat_held', true)
            ->whereNull('accepted_at')
            ->whereNull('declined_at')
            ->where('expires_at', '<=', now())
            ->chunkById(100, function (Collection $offers): void {
                foreach ($offers as $offer) {
                    $this->expire($offer);
                }
            });
    }

    private function expire(Offer $offer): void
    {
        DB::transaction(function () use ($offer): void {
            /** @var Offer|null $locked */
            $locked = Offer::query()
                ->whereKey($offer->getKey())
                ->lockForUpdate()
                ->first();

            // Answered since the chunk was read: leave it alone.
            if ($locked === null || ! $locked->seat_held || $locked->isAccepted() || $locked->isDeclined()) {
                return;
            }

            $locked->forceFill(['seat_held' => false])->save();

            /** @var Application|null $application */
            $application = Application::query()
                ->whereKey($locked->application_id)
                ->lockForUpdate()
                ->first();

            if ($application?->status === ApplicationStatus::OfferIssued) {
                $application->forceFill(['status' => ApplicationStatus::Expired])->save();
            }
        });
    }
}
