<?php

declare(strict_types=1);

namespace App\Modules\Students\Services;

use App\Modules\Platform\Models\File;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Enums\DocumentType;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentDocument;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

/**
 * Owns the lifecycle of a student document: store the bytes, record the metadata,
 * and hand out signed links.
 *
 * Documents are private. Nothing serves them from the public directory — every
 * download is a signed URL that expires, and deleting a document deletes both the
 * row and the stored object so an orphaned file cannot linger.
 */
final class StudentDocumentService
{
    public function store(
        Student $student,
        UploadedFile $upload,
        DocumentType $type,
        ?CarbonInterface $expiresAt = null,
    ): StudentDocument {
        if ($expiresAt !== null && CarbonImmutable::parse($expiresAt->toDateString())->endOfDay()->isPast()) {
            throw ValidationException::withMessages([
                'expires_at' => __('academics.document.expiry_in_past'),
            ]);
        }

        $disk = $this->disk();
        $key = $upload->store('student-documents/'.$student->getKey(), $disk);

        if (! is_string($key)) {
            throw ValidationException::withMessages([
                'file' => __('academics.document.upload_failed'),
            ]);
        }

        $path = $upload->getRealPath();
        $checksum = $path === false ? '' : (string) hash_file('sha256', $path);

        return DB::transaction(function () use ($student, $upload, $type, $expiresAt, $disk, $key, $checksum): StudentDocument {
            /** @var File $file */
            $file = File::query()->create([
                'disk' => $disk,
                'key' => $key,
                'original_name' => $upload->getClientOriginalName(),
                'mime' => $upload->getClientMimeType(),
                'size' => $upload->getSize() ?: 0,
                'checksum' => $checksum,
                'visibility' => 'private',
                'uploaded_by' => auth()->id(),
            ]);

            /** @var StudentDocument $document */
            $document = $student->documents()->create([
                'file_id' => $file->getKey(),
                'document_type' => $type,
                'expires_at' => $expiresAt?->toDateString(),
            ]);

            // Back-reference so a file can be traced to the record it belongs to.
            $file->forceFill([
                'attachable_type' => $document->getMorphClass(),
                'attachable_id' => $document->getKey(),
            ])->save();

            return $document;
        });
    }

    public function delete(StudentDocument $document): void
    {
        DB::transaction(function () use ($document): void {
            $file = $document->file;

            $document->delete();

            if ($file === null) {
                return;
            }

            Storage::disk($file->disk)->delete($file->key);
            $file->delete();
        });
    }

    /**
     * A short-lived signed link. The signature is the authorisation, so it is only
     * ever produced for a caller that already passed the document policy — and
     * never for a document in another branch while a branch context is active.
     *
     * @throws AuthorizationException when the document belongs to another branch
     */
    public function temporaryDownloadUrl(StudentDocument $document): string
    {
        $context = app(BranchContext::class);

        if ($context->has() && $document->student?->branch_id !== $context->id()) {
            throw new AuthorizationException(__('academics.document.not_in_branch'));
        }

        return URL::temporarySignedRoute(
            'student-documents.download',
            CarbonImmutable::now()->addMinutes((int) config('institute.document_link_minutes', 10)),
            ['document' => $document->getKey()],
        );
    }

    private function disk(): string
    {
        return (string) config('institute.documents_disk', 'local');
    }
}
