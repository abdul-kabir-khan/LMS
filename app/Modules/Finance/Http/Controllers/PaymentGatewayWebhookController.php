<?php

declare(strict_types=1);

namespace App\Modules\Finance\Http\Controllers;

use App\Modules\Finance\Enums\GatewayCallbackStatus;
use App\Modules\Finance\Enums\WebhookEventStatus;
use App\Modules\Finance\Gateways\PaymentGateway;
use App\Modules\Finance\Jobs\ApplyGatewayPayment;
use App\Modules\Finance\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Inbound provider callback (API_AND_INTEGRATION.md §5–6, ADR-013).
 *
 * Order matters: the body size is checked, the signature is verified, the
 * callback is parsed, and only then is a webhook event stored. Nothing here
 * writes a payment — a succeeded callback queues the idempotent command, so a
 * provider that retries gets the same single payment.
 */
final class PaymentGatewayWebhookController
{
    public function __invoke(Request $request, PaymentGateway $gateway): JsonResponse
    {
        $payload = $request->getContent();

        if (strlen($payload) > (int) config('finance.webhook_max_bytes')) {
            return response()->json(['status' => 'payload_too_large'], 413);
        }

        if (! $gateway->verifySignature($payload, $request->headers->all())) {
            $this->store($gateway, $payload, WebhookEventStatus::Invalid, 'Signature verification failed.');

            return response()->json(['status' => 'invalid_signature'], 401);
        }

        try {
            $callback = $gateway->parseCallback($payload);
        } catch (InvalidArgumentException $exception) {
            $this->store($gateway, $payload, WebhookEventStatus::Invalid, $exception->getMessage());

            return response()->json(['status' => 'unreadable_callback'], 400);
        }

        try {
            $event = WebhookEvent::create([
                'provider' => $gateway->name(),
                'event_id' => $callback->eventId,
                'gateway_txn_id' => $callback->transactionId,
                'payload' => $payload,
                'status' => WebhookEventStatus::Received,
                'received_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // The provider retried: the first delivery already owns this transaction.
            return response()->json(['status' => 'duplicate'], 200);
        }

        if ($callback->status !== GatewayCallbackStatus::Succeeded) {
            $event->forceFill(['status' => WebhookEventStatus::Ignored])->save();

            return response()->json(['status' => 'ignored'], 200);
        }

        ApplyGatewayPayment::dispatch($event->getKey());

        return response()->json(['status' => 'accepted'], 202);
    }

    private function store(
        PaymentGateway $gateway,
        string $payload,
        WebhookEventStatus $status,
        string $reason,
    ): void {
        WebhookEvent::create([
            'provider' => $gateway->name(),
            'payload' => $payload,
            'status' => $status,
            'failure_reason' => $reason,
            'received_at' => now(),
        ]);
    }
}
