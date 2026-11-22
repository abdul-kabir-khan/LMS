<?php

declare(strict_types=1);

namespace App\Modules\Finance\Actions;

use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Services\FinanceService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Records money received against an issued invoice, by an identified collector,
 * and posts the matching ledger entry.
 */
final class RecordPaymentAction
{
    public function __construct(
        private readonly FinanceService $finance,
    ) {}

    public function handle(
        Invoice $invoice,
        int $amountPaisa,
        PaymentMethod $method,
        Model $collector,
        ?CarbonInterface $paidAt = null,
        ?string $reference = null,
    ): Payment {
        return $this->finance->recordPayment($invoice, $amountPaisa, $method, $collector, $paidAt, $reference);
    }
}
