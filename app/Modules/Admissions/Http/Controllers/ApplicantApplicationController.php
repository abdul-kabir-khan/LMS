<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Academics\Services\PublishedCatalog;
use App\Modules\Admissions\Actions\SubmitApplicationAction;
use App\Modules\Admissions\Enums\ApplicationDocumentType;
use App\Modules\Admissions\Http\Requests\SubmitApplicationRequest;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Platform\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

/**
 * The application form (ROADMAP Phase 3).
 *
 * Reached only with a verified applicant account, and only ever offers the
 * published courses of the applicant's own branch. A course from another branch
 * is treated as non-existent so the form cannot be used to probe the catalog.
 */
final class ApplicantApplicationController
{
    public function create(Request $request, PublishedCatalog $catalog): View
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        // A staff account is authenticated but is not an applicant; treat it as
        // not found rather than showing a form it can never submit.
        $this->applicantOrFail($user);

        return view('applicant.application', [
            'courses' => $catalog->forBranch($this->branchId($user)),
            'selectedCourseId' => $request->integer('course'),
        ]);
    }

    public function store(
        SubmitApplicationRequest $request,
        PublishedCatalog $catalog,
        SubmitApplicationAction $action,
    ): RedirectResponse {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        $this->applicantOrFail($user);

        $course = $catalog->find($this->branchId($user), $request->integer('course_id'));

        abort_if($course === null, 404);

        $action->handle($user, $course, $this->documents($request));

        return redirect()
            ->route('applicant.status')
            ->with('status', __('admissions.application.submitted'));
    }

    private function applicantOrFail(User $user): Applicant
    {
        return Applicant::query()->where('user_id', $user->getKey())->firstOrFail();
    }

    private function branchId(User $user): int
    {
        return (int) $user->getAttribute('branch_id');
    }

    /**
     * Uploads keyed by document type value — PHP arrays cannot be keyed by an enum
     * instance, only by its scalar value.
     *
     * @return array<string, UploadedFile>
     */
    private function documents(SubmitApplicationRequest $request): array
    {
        $documents = [];

        foreach (ApplicationDocumentType::cases() as $type) {
            $upload = $request->file($type->value);

            if ($upload instanceof UploadedFile) {
                $documents[$type->value] = $upload;
            }
        }

        return $documents;
    }
}
