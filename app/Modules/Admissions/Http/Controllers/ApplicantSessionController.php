<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Platform\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Applicant sign-in. Separate from the staff panel: applicants hold no panel
 * permissions, so they cannot sign in there (`canAccessPanel`).
 */
final class ApplicantSessionController
{
    public function create(): View
    {
        return view('applicant.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        // Staff must enter through the panel's MFA challenge, including dual-role accounts.
        if (! Auth::attemptWhen(
            $credentials,
            fn (User $user): bool => $user->isActive() && $user->hasRole('applicant') && ! $user->hasAnyRole([...User::STAFF_ROLES, 'instructor']),
            $request->boolean('remember'),
        )) {
            throw ValidationException::withMessages([
                'email' => __('ui.applicant.invalid_credentials'),
            ]);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('applicant.status'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
