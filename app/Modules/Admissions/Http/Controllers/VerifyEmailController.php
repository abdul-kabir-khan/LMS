<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Platform\Models\User;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;

/**
 * Consumes the signed verification link sent by `Registered`.
 *
 * `EmailVerificationRequest` validates the signature, expiry and email hash, so
 * a forwarded or tampered link cannot verify someone else's account.
 */
final class VerifyEmailController
{
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        $user = $request->user();

        // fulfill() marks the address verified and fires the Verified event.
        if ($user instanceof User && ! $user->hasVerifiedEmail()) {
            $request->fulfill();
        }

        return redirect()
            ->route('applicant.status')
            ->with('status', __('ui.applicant.verified'));
    }
}
