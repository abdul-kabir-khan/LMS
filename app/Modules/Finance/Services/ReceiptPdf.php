<?php

declare(strict_types=1);

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Receipt;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Renders a receipt to PDF bytes.
 *
 * The document is built from a Blade view with inline styling so it renders the
 * same everywhere, and remote content is disabled: a receipt must never pull
 * anything from the network while being generated.
 */
final class ReceiptPdf
{
    public function render(Receipt $receipt): string
    {
        $receipt->loadMissing([
            'payment.invoice.enrollment.student',
            'payment.recorder',
            'branch',
        ]);

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('finance.receipt', ['receipt' => $receipt])->render());
        $dompdf->setPaper('a4');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
