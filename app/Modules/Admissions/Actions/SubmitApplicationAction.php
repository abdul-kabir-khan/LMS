<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Actions;

use App\Modules\Academics\Models\Course;
use App\Modules\Admissions\Enums\ApplicationDocumentType;
use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Models\Applicant;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Models\ApplicationDocument;
use App\Modules\Platform\Models\File;
use App\Modules\Platform\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Submits an applicant's application with its documents (FR-ADM-02, FR-ADM-03).
 *
 * Three things make this more than an insert:
 *
 * 1. The course must still be open to this applicant — published, and in the
 *    applicant's own branch. The controller resolves the course the same way,
 *    but the check lives here so no future caller can skip it.
 * 2. Duplicates are blocked for one applicant and one course within 24 hours.
 *    That is a read followed by an insert, so the applicant's profile row is
 *    locked first: two clicks arriving together then queue behind one lock
 *    instead of both passing the check.
 * 3. Bytes are written before the rows commit and deleted again if the
 *    transaction rolls back, so a failed submission leaves no orphaned files.
 */
final class SubmitApplicationAction
{
    private const DUPLICATE_WINDOW_HOURS = 24;

    /**
     * @param  array<string, UploadedFile>  $documents  keyed by ApplicationDocumentType value
     *
     * @throws ValidationException when the course is closed or the application duplicates one
     */
    public function handle(User $applicantUser, Course $course, array $documents = []): Application
    {
        $branchId = (int) $applicantUser->getAttribute('branch_id');

        if ($course->trashed() || ! $course->is_published || (int) $course->branch_id !== $branchId) {
            throw ValidationException::withMessages([
                'course_id' => __('admissions.application.course_unavailable'),
            ]);
        }

        $applicant = Applicant::query()->where('user_id', $applicantUser->getKey())->first();

        if ($applicant === null) {
            throw (new ModelNotFoundException)->setModel(Applicant::class);
        }

        $disk = (string) config('institute.documents_disk', 'local');

        /** @var list<string> $written */
        $written = [];

        try {
            return DB::transaction(function () use ($applicant, $applicantUser, $course, $branchId, $documents, $disk, &$written): Application {
                Applicant::query()->whereKey($applicant->getKey())->lockForUpdate()->first();

                $duplicate = Application::query()
                    ->where('applicant_user_id', $applicantUser->getKey())
                    ->where('course_id', $course->getKey())
                    ->where('created_at', '>=', now()->subHours(self::DUPLICATE_WINDOW_HOURS))
                    ->exists();

                if ($duplicate) {
                    throw ValidationException::withMessages([
                        'course_id' => __('admissions.application.duplicate'),
                    ]);
                }

                /** @var Application $application */
                $application = Application::query()->create([
                    'branch_id' => $branchId,
                    'applicant_user_id' => $applicantUser->getKey(),
                    'course_id' => $course->getKey(),
                    'status' => ApplicationStatus::Submitted,
                    'source' => 'web',
                    'submitted_at' => now(),
                ]);

                foreach ($documents as $type => $upload) {
                    $written[] = $this->attach($application, ApplicationDocumentType::from($type), $upload, $disk);
                }

                return $application;
            });
        } catch (\Throwable $exception) {
            // Storage is not part of the transaction: remove the bytes the rolled
            // back rows were going to point at.
            foreach ($written as $key) {
                Storage::disk($disk)->delete($key);
            }

            throw $exception;
        }
    }

    /**
     * Store one upload, record its metadata and link it to the application.
     *
     * @return string the object key, so a rolled-back transaction can delete it
     */
    private function attach(
        Application $application,
        ApplicationDocumentType $type,
        UploadedFile $upload,
        string $disk,
    ): string {
        $key = $upload->store('application-documents/'.$application->getKey(), $disk);

        if (! is_string($key)) {
            throw ValidationException::withMessages([
                'documents' => __('admissions.application.upload_failed'),
            ]);
        }

        $path = $upload->getRealPath();
        $checksum = $path === false ? '' : (string) hash_file('sha256', $path);

        /** @var File $file */
        $file = File::query()->create([
            'disk' => $disk,
            'key' => $key,
            'original_name' => $upload->getClientOriginalName(),
            'mime' => $upload->getClientMimeType(),
            'size' => $upload->getSize() ?: 0,
            'checksum' => $checksum,
            'visibility' => 'private',
            'uploaded_by' => $application->applicant_user_id,
        ]);

        /** @var ApplicationDocument $document */
        $document = $application->documents()->create([
            'file_id' => $file->getKey(),
            'document_type' => $type,
        ]);

        // Back-reference so a file can be traced to the record it belongs to.
        $file->forceFill([
            'attachable_type' => $document->getMorphClass(),
            'attachable_id' => $document->getKey(),
        ])->save();

        return $key;
    }
}
