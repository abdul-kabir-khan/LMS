<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Admissions\Actions\RespondToOfferAction;
use App\Modules\Admissions\Models\Offer;
use App\Modules\Platform\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The applicant's answer to an offer (FR-ADM-06).
 *
 * Ownership is checked before anything else, and someone else's offer is
 * reported as missing rather than forbidden: an applicant must not be able to
 * tell whether a given offer exists.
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
