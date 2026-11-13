<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Admissions\Models\Applicant;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The applicant's account page. Reached only after email verification, which is
 * where the application form will live.
 */
final class ApplicantStatusController
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        $applicant = Applicant::query()->where('user_id', $user?->id)->first();

        return view('applicant.status', [
            'user' => $user,
            'applicant' => $applicant,
        ]);
    }
}
