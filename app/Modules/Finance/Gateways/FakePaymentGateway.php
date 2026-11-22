<?php

declare(strict_types=1);

namespace App\Modules\Finance\Gateways;

use App\Modules\Finance\Enums\GatewayCallbackStatus;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A provider that exists only so signed callbacks can be exercised without a
 * merchant account (ADR-013).
 *
 * It signs with HMAC-SHA256: the `X-Gateway-Signature` header must equal the
 * hex digest of the raw body under the configured secret. An empty secret fails
 * every check, so a misconfigured deployment cannot accept unverified money.
 */
final class FakePaymentGateway implements PaymentGateway
{
    private const SIGNATURE_HEADER = 'x-gateway-signature';

    private const REQUIRED_FIELDS = ['event_id', 'transaction_id', 'invoice_number', 'amount_paisa', 'status', 'paid_at'];

    public function __construct(
        private readonly string $secret,
    ) {}

    public function name(): string
    {
        return 'fake';
    }

    /** @param array<string, mixed> $headers */
    public function verifySignature(string $payload, array $headers): bool
    {
        if ($this->secret === '') {
            return false;
        }

        $signature = $headers[self::SIGNATURE_HEADER] ?? null;

        if (is_array($signature)) {
            $signature = reset($signature);
        }

        return is_string($signature) && hash_equals($this->sign($payload), $signature);
    }

    /** Produce the header value a provider would send for this body. */
    public function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->secret);
    }

    public function parseCallback(string $payload): GatewayCallback
    {
        $data = json_decode($payload, true);

        if (! is_array($data)) {
            throw new InvalidArgumentException('The gateway callback is not valid JSON.');
        }

        foreach (self::REQUIRED_FIELDS as $field) {
            if (! array_key_exists($field, $data)) {
                throw new InvalidArgumentException("The gateway callback is missing {$field}.");
            }
        }

        try {
            $status = GatewayCallbackStatus::from((string) $data['status']);
            $paidAt = CarbonImmutable::parse((string) $data['paid_at']);
        } catch (\Throwable $exception) {
            throw new InvalidArgumentException('The gateway callback has an unreadable status or date.', previous: $exception);
        }

        return new GatewayCallback(
            eventId: (string) $data['event_id'],
            transactionId: (string) $data['transaction_id'],
            invoiceNumber: (string) $data['invoice_number'],
            amountPaisa: (int) $data['amount_paisa'],
            status: $status,
            paidAt: $paidAt,
        );
    }
}
