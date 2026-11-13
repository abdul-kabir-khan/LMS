<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Admissions\Http\Requests\RegisterApplicantRequest;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Platform\Models\User;
use App\Modules\Platform\Support\LaunchBranch;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Applicant account registration (ROADMAP Phase 3).
 *
 * The account is created first and the application later, so an applicant can
 * leave and come back: a half-filled application must survive a closed tab.
 * The email must be verified before the application form is reachable
 * (SECURITY.md §1).
 */
final class ApplicantRegistrationController
{
    public function create(): View
    {
        return view('applicant.register');
    }

    public function store(RegisterApplicantRequest $request, LaunchBranch $launchBranch): RedirectResponse
    {
        /** @var array<string, mixed> $data */
        $data = $request->validated();

        $branch = $launchBranch->current();

        $user = DB::transaction(function () use ($data, $branch): User {
            $user = User::create([
                'name' => trim($data['first_name'].' '.$data['last_name']),
                'email' => $data['email'],
                'password' => $data['password'],
                'branch_id' => $branch->id,
                'status' => 'active',
                'locale' => 'en',
                'timezone' => $branch->timezone,
            ]);

            $user->assignRole('applicant');

            Applicant::create([
                'user_id' => $user->id,
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'dob' => $data['dob'] ?? null,
                'gender' => $data['gender'] ?? null,
                'phone' => $data['phone'],
                'cnic' => $data['cnic'] ?? null,
                'city' => $data['city'] ?? null,
            ]);

            return $user;
        });

        // Sends the signed verification link (MustVerifyEmail on the User model).
        event(new Registered($user));

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()
            ->route('applicant.status')
            ->with('status', __('ui.applicant.registered'));
    }
}
