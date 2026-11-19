<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Http\Controllers;

use App\Modules\Admissions\Models\ApplicationDocument;
use App\Modules\Platform\Support\BranchContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves an application document over its signed URL.
 *
 * The `signed` middleware has proven the URL was issued by this application, so
 * the signature is the authorisation. A signed-in staff member's branch context
 * still applies: a link to another branch's application is treated as missing.
 */
final class ApplicationDocumentDownloadController
{
    public function __invoke(Request $request, ApplicationDocument $document): StreamedResponse
    {
        $context = app(BranchContext::class);

        if ($request->user() !== null && $context->has() && $document->application?->branch_id !== $context->id()) {
            abort(404);
        }

        $file = $document->file;

        abort_if($file === null, 404);

        $disk = Storage::disk($file->disk);

        abort_unless($disk->exists($file->key), 404);

        return $disk->download($file->key, $file->original_name);
    }
}
