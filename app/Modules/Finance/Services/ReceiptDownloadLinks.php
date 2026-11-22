<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Receipt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\URL;

/**
 * Builds the short-lived signed link a receipt is downloaded through.
 *
 * Only callers that have already passed the receipt policy ask for one, so a link
 * is never produced for staff in another branch.
 */
final class ReceiptDownloadLinks
{
    public function for(Receipt $receipt): string
    {
        return URL::temporarySignedRoute(
            'receipts.download',
            CarbonImmutable::now()->addMinutes((int) config('finance.receipt_link_minutes', 10)),
            ['receipt' => $receipt->getKey()],
        );
    }
}
