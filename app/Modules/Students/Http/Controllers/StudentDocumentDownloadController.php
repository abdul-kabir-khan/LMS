<?php

declare(strict_types=1);

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Platform\Support\BranchContext;
use App\Modules\Students\Models\StudentDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a student document over its signed URL.
 *
 * The `signed` middleware has already proven the URL was issued by this
 * application and has not expired, so an anonymous holder may download: the
 * signature is the authorisation and links are handed to applicants and
 * guardians who have no account. When a signed-in staff member presents a link
 * from another branch, though, their own branch context applies and the record
 * is treated as not found.
 */
final class StudentDocumentDownloadController
{
    public function __invoke(Request $request, StudentDocument $document): StreamedResponse
    {
        $context = app(BranchContext::class);

        if ($request->user() !== null && $context->has() && $document->student?->branch_id !== $context->id()) {
            abort(404);
        }

        $file = $document->file;

        abort_if($file === null, 404);

        $disk = Storage::disk($file->disk);

        abort_unless($disk->exists($file->key), 404);

        return $disk->download($file->key, $file->original_name);
    }
}
