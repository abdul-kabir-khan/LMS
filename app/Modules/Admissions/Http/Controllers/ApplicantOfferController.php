<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Admissions\Actions\RespondToOfferAction;
use App\Modules\Admissions\Models\Offer;
use App\Modules\Platform\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The applicant's answer to an offer (FR-ADM-06).
 *
 * Ownership is checked before anything else, and someone else's offer is
 * reported as missing rather than forbidden: an applicant must not be able to
 * tell whether a given offer exists.
 *
 * The answer is given on a confirmation page because declining releases the seat
 * for good: a stray tap on the status page must not cost the applicant a place.
 */
final class ApplicantOfferController
{
    public function accept(Request $request, Offer $offer, RespondToOfferAction $action): RedirectResponse
    {
        return $this->respond($request, $offer, fn (): Offer => $action->accept($offer));
    }

    public function decline(Request $request, Offer $offer, RespondToOfferAction $action): RedirectResponse
    {
        return $this->respond($request, $offer, fn (): Offer => $action->decline($offer));
    }

    /**
     * Shows what the chosen answer will do before it is posted.
     */
    public function confirm(Request $request, Offer $offer, string $answer): View|RedirectResponse
    {
        abort_unless(in_array($answer, ['accept', 'decline'], true), 404);

        $user = $request->user();

        abort_unless($user instanceof User, 403);

        abort_unless($offer->application?->applicant_user_id === $user->getKey(), 404);

        // Nothing left to confirm: the offer was answered or its deadline passed.
        if (! $offer->isPending()) {
            return redirect()
                ->route('applicant.status')
                ->withErrors(['offer' => __('admissions.offer.cannot_respond')]);
        }

        return view('applicant.offer-confirm', [
            'offer' => $offer,
            'answer' => $answer,
            'timezone' => $user->timezone ?? config('app.timezone'),
        ]);
    }

    /**
     * @param  callable(): Offer  $respond
     */
    private function respond(Request $request, Offer $offer, callable $respond): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        abort_unless($offer->application?->applicant_user_id === $user->getKey(), 404);

        $respond();

        return redirect()
            ->route('applicant.status')
            ->with('status', __('admissions.offer.answered'));
    }
}
