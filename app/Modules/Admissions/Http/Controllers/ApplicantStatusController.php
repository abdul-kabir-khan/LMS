<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\Application;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The applicant's account page. Reached only after email verification: it shows
 * the application they have submitted, or the way to start one.
 */
final class ApplicantStatusController
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        $applicant = Applicant::query()->where('user_id', $user?->id)->first();

        $application = Application::query()
            ->where('applicant_user_id', $user?->id)
            ->with('course')
            ->latest('id')
            ->first();

        return view('applicant.status', [
            'user' => $user,
            'applicant' => $applicant,
            'application' => $application,
        ]);
    }
}
