<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Models\Receipt;
use App\Modules\Platform\Support\BranchContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a receipt over its signed URL.
 *
 * The `signed` middleware has already proven the URL was issued here and has not
 * expired, so the signature is the authorisation — the same rule student
 * documents follow. A signed-in staff member presenting a link while a different
 * branch is active is refused, so a forwarded link does not cross branches. A
 * receipt that was never rendered has nothing to serve.
 */
final class ReceiptDownloadController
{
    public function __invoke(Request $request, Receipt $receipt): StreamedResponse
    {
        $context = app(BranchContext::class);

        if ($request->user() !== null && $context->has() && $receipt->branch_id !== $context->id()) {
            abort(404);
        }

        if ($request->routeIs('applicant.receipts.download')) {
            $student = $receipt->payment?->invoice?->enrollment?->student;
            $user = $request->user();
            abort_unless($user !== null && $user->isActive() && $student !== null
                && $student->user_id === $user->id && $student->branch_id === $user->branch_id, 404);
        }

        $file = $receipt->pdfFile;

        abort_if($file === null, 404);

        $disk = Storage::disk($file->disk);

        abort_unless($disk->exists($file->key), 404);

        return $disk->download($file->key, $file->original_name);
    }
}
