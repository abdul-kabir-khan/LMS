<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\Application;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ApplicantStatusController
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        $applicant = Applicant::query()->where('user_id', $user?->id)->first();

        // Every application, not just the newest: a re-application must not hide
        // the one before it.
        $applications = Application::query()
            ->where('applicant_user_id', $user?->id)
            ->with(['course', 'offer.batch', 'decision', 'documents.file'])
            ->latest('id')
            ->get();

        /** @var Application|null $application */
        $application = $applications->first();

        // Something happened since the applicant last looked at this page. A first
        // visit has nothing to compare against, so it never claims an update.
        $changedSinceLastView = $application !== null
            && $application->applicant_viewed_at !== null
            && $application->updated_at?->gt($application->applicant_viewed_at);

        if ($application !== null) {
            // Query builder on purpose: save() would bump `updated_at` and make the
            // page look changed again on the next visit.
            Application::query()
                ->whereKey($application->getKey())
                ->update(['applicant_viewed_at' => now()]);
        }

        return view('applicant.status', [
            'user' => $user,
            'applicant' => $applicant,
            'application' => $application,
            'applications' => $applications,
            'changedSinceLastView' => (bool) $changedSinceLastView,
            // Timestamps are stored in UTC; the applicant sees them on their own clock.
            'timezone' => $user->timezone ?? config('app.timezone'),
        ]);
    }
}
