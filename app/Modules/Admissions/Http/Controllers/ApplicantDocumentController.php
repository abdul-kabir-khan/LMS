<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Admissions\Actions\ReplaceApplicationDocumentAction;
use App\Modules\Admissions\Enums\ApplicationDocumentType;
use App\Modules\Admissions\Models\Application;
use App\Modules\Platform\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Replacing one document on the applicant's own pending application.
 *
 * Ownership is checked first, and someone else's application is reported as
 * missing so an applicant cannot probe which application ids exist.
 */
final class ApplicantDocumentController
{
    public function store(
        Request $request,
        Application $application,
        ReplaceApplicationDocumentAction $action,
    ): RedirectResponse {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        abort_unless($application->applicant_user_id === $user->getKey(), 404);

        $validated = $request->validate([
            'document_type' => ['required', Rule::enum(ApplicationDocumentType::class)],
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $upload = $request->file('document');

        if (! $upload instanceof UploadedFile) {
            throw ValidationException::withMessages([
                'document' => __('admissions.application.upload_failed'),
            ]);
        }

        $action->handle(
            $application,
            ApplicationDocumentType::from((string) $validated['document_type']),
            $upload,
        );

        return redirect()
            ->route('applicant.status')
            ->with('status', __('admissions.application.document_replaced'));
    }
}
