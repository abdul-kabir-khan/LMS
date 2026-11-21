<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Actions;

use App\Modules\Admissions\Enums\ApplicationDocumentType;
use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Models\ApplicationDocument;
use App\Modules\Platform\Models\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Replaces one document on an application that is still being reviewed.
 *
 * Without this, an applicant who notices an unreadable scan has no way to correct
 * it and can only wait to be rejected for a document they already know is wrong.
 *
 * Documents freeze once a decision exists: the decision refers to what was
 * reviewed, so changing it afterwards would rewrite the basis of that decision.
 */
final class ReplaceApplicationDocumentAction
{
    /**
     * @throws ValidationException when the application already has a decision
     */
    public function handle(
        Application $application,
        ApplicationDocumentType $type,
        UploadedFile $upload,
    ): ApplicationDocument {
        if (! $application->isAwaitingDecision()) {
            throw ValidationException::withMessages([
                'document' => __('admissions.application.documents_locked'),
            ]);
        }

        $disk = (string) config('institute.documents_disk', 'local');
        $key = $upload->store('application-documents/'.$application->getKey(), $disk);

        if (! is_string($key)) {
            throw ValidationException::withMessages([
                'document' => __('admissions.application.upload_failed'),
            ]);
        }

        $path = $upload->getRealPath();
        $checksum = $path === false ? '' : (string) hash_file('sha256', $path);

        /** @var File|null $previous */
        $previous = $application->documents()
            ->where('document_type', $type->value)
            ->first()
            ?->file;

        try {
            $document = DB::transaction(function () use ($application, $type, $upload, $disk, $key, $checksum): ApplicationDocument {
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
                $document = $application->documents()->updateOrCreate(
                    ['document_type' => $type],
                    ['file_id' => $file->getKey(), 'verified_at' => null, 'verified_by' => null],
                );

                $file->forceFill([
                    'attachable_type' => $document->getMorphClass(),
                    'attachable_id' => $document->getKey(),
                ])->save();

                return $document;
            });
        } catch (\Throwable $exception) {
            // Storage is not part of the transaction: drop the bytes nothing points at.
            Storage::disk($disk)->delete($key);

            throw $exception;
        }

        // The replaced file is no longer referenced: remove its bytes and its row.
        if ($previous !== null) {
            Storage::disk($previous->disk)->delete($previous->key);
            $previous->delete();
        }

        return $document;
    }
}
