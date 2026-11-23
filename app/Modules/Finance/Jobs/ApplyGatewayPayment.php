<?php

declare(strict_types=1);

namespace App\Modules\Finance\Jobs;

use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Enums\WebhookEventStatus;
use App\Modules\Finance\Gateways\PaymentGateway;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\WebhookEvent;
use App\Modules\Finance\Services\FinanceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Turns a verified, stored callback into a payment and its ledger entry.
 *
 * Idempotent by construction: an event that is no longer `received` is skipped,
 * and the transaction id is the payment's own idempotency key, so a retried job
 * after a partial failure still credits the money once (ADR-013, FR-FIN-06).
 *
 * Online money is receipted exactly like cash: the receipt (and its email) is
 * issued before the event is marked processed, so a retry finishes the work.
 */
class ApplyGatewayPayment implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly int $eventId,
    ) {}

    public function handle(FinanceService $finance, PaymentGateway $gateway): void
    {
        // A retried delivery, or one already settled, is not this job's work.
        $event = WebhookEvent::query()
            ->where('status', WebhookEventStatus::Received)
            ->find($this->eventId);

        if ($event === null) {
            return;
        }

        try {
            $callback = $gateway->parseCallback($event->payload);
        } catch (InvalidArgumentException $exception) {
            $this->fail($event, $exception->getMessage());

            return;
        }

        // @allow-cross-branch: a callback names an invoice number, not a branch.
        $invoice = Invoice::withoutBranchScope(fn (): ?Invoice => Invoice::query()
            ->where('number', $callback->invoiceNumber)
            ->first());

        if ($invoice === null) {
            $this->fail($event, "No invoice matches {$callback->invoiceNumber}.");

            return;
        }

        try {
            $payment = $finance->recordPayment(
                invoice: $invoice,
                amountPaisa: $callback->amountPaisa,
                method: PaymentMethod::Gateway,
                paidAt: $callback->paidAt,
                reference: $callback->transactionId,
                gatewayTxnId: $callback->transactionId,
            );
        } catch (InvalidArgumentException $exception) {
            $this->fail($event, $exception->getMessage());

            return;
        }

        // Same receipt the cash path issues. `recordPayment()` is idempotent, so
        // a retry reaches this with the receipt already in place.
        $finance->issueReceiptFor($payment);

        $event->update(['status' => WebhookEventStatus::Processed]);
    }

    /** A refused callback is kept with its reason so staff can see what arrived. */
    private function fail(WebhookEvent $event, string $reason): void
    {
        $event->update([
            'status' => WebhookEventStatus::Failed,
            'failure_reason' => Str::limit($reason, 250),
        ]);
    }
}
