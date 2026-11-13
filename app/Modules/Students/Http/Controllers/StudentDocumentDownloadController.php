<?php

declare(strict_types=1);

namespace App\Modules\Students\Http\Controllers;

use App\Modules\Students\Models\StudentDocument;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a student document over its signed URL.
 *
 * The `signed` middleware has already proven the URL was issued by this
 * application and has not expired, so the only checks left are that the record
 * and its object still exist.
 */
final class StudentDocumentDownloadController
{
    public function __invoke(StudentDocument $document): StreamedResponse
    {
        $file = $document->file;

        abort_if($file === null, 404);

        $disk = Storage::disk($file->disk);

        abort_unless($disk->exists($file->key), 404);

        return $disk->download($file->key, $file->original_name);
    }
}
