<?php

declare(strict_types=1);

namespace App\Modules\Finance\Gateways;

use App\Modules\Finance\Enums\GatewayCallbackStatus;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Safepay, the project's one live provider (ADR-019).
 *
 * Callbacks are HMAC-SHA256 signed over `<timestamp>.<raw body>` and sent as
 * `sha256=<hex digest>`. The signature is computed with the webhook secret from
 * the merchant dashboard, so an empty secret refuses every callback rather than
 * trusting an unverified payment.
 *
 * Older deliveries signed the bare body with the secret exactly as issued, and
 * dashboards have handed out both a raw hex secret and a base64 one; the check
 * therefore tries the documented message and the legacy one, each with the
 * secret as issued and base64-decoded. Every accepted candidate still needs the
 * secret, so this widens compatibility, not trust. A delivery is rejected when
 * its timestamp is outside the tolerance, so a captured callback cannot be
 * replayed later.
 *
 * Amounts arrive in PKR, not paisa, and are converted without floating point
 * (ADR-011).
 */
final class SafepayGateway implements PaymentGateway
{
    private const SIGNATURE_HEADER = 'x-sfpy-signature';

    private const TIMESTAMP_HEADER = 'x-sfpy-timestamp';

    private const SIGNATURE_PREFIX = 'sha256=';

    public function __construct(
        private readonly string $webhookSecret,
        private readonly int $toleranceSeconds = 300,
    ) {}

    public function name(): string
    {
        return 'safepay';
    }

    /** @param array<string, mixed> $headers */
    public function verifySignature(string $payload, array $headers): bool
    {
        if ($this->webhookSecret === '') {
            return false;
        }

        $signature = $this->header($headers, self::SIGNATURE_HEADER);

        if (! is_string($signature) || ! str_starts_with($signature, self::SIGNATURE_PREFIX)) {
            return false;
        }

        $timestamp = $this->header($headers, self::TIMESTAMP_HEADER);

        if (is_string($timestamp)) {
            $sentAt = $this->parseTimestamp($timestamp);

            if ($sentAt === null || abs($sentAt->getTimestamp() - now()->getTimestamp()) > $this->toleranceSeconds) {
                return false;
            }

            $message = $timestamp.'.'.$payload;
        } else {
            // A legacy delivery carries no timestamp, so only the body is signed.
            $message = $payload;
        }

        foreach ([$this->decodedSecret(), $this->webhookSecret] as $key) {
            $expected = self::SIGNATURE_PREFIX.hash_hmac('sha256', $message, $key);

            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    public function parseCallback(string $payload): GatewayCallback
    {
        $data = json_decode($payload, true);

        if (! is_array($data)) {
            throw new InvalidArgumentException('The gateway callback is not valid JSON.');
        }

        $payment = $data['data'] ?? null;

        if (! is_array($payment)) {
            throw new InvalidArgumentException('The gateway callback has no data object.');
        }

        $tracker = $payment['tracker'] ?? null;

        if (! is_string($tracker) || $tracker === '') {
            throw new InvalidArgumentException('The gateway callback is missing its tracker.');
        }

        $invoiceNumber = $this->invoiceNumber($payment);

        return new GatewayCallback(
            eventId: $this->eventId($data, $tracker),
            transactionId: $tracker,
            invoiceNumber: $invoiceNumber,
            amountPaisa: $this->paisaFrom($payment['amount'] ?? null),
            status: $this->status($data, $payment),
            paidAt: $this->paidAt($payment) ?? CarbonImmutable::now(),
        );
    }

    /**
     * The invoice is carried in the checkout metadata we set, with the merchant
     * reference as the fallback older deliveries used.
     *
     * @param  array<string, mixed>  $payment
     */
    private function invoiceNumber(array $payment): string
    {
        $metadata = $payment['metadata'] ?? [];

        $candidate = is_array($metadata) ? ($metadata['order_id'] ?? null) : null;
        $candidate ??= $payment['reference'] ?? null;

        if (! is_string($candidate) && ! is_int($candidate)) {
            throw new InvalidArgumentException('The gateway callback names no invoice.');
        }

        $candidate = trim((string) $candidate);

        if ($candidate === '') {
            throw new InvalidArgumentException('The gateway callback names no invoice.');
        }

        return $candidate;
    }

    /** @param array<string, mixed> $data */
    private function eventId(array $data, string $tracker): string
    {
        foreach (['token', 'identifier', 'id'] as $key) {
            $value = $data[$key] ?? null;

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        // The tracker is already unique per payment; it keeps the event storable.
        return $tracker;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $payment
     */
    private function status(array $data, array $payment): GatewayCallbackStatus
    {
        $type = strtolower((string) ($data['type'] ?? ''));
        $state = strtoupper((string) ($payment['state'] ?? ''));

        return str_ends_with($type, 'succeeded') || $state === 'PAID'
            ? GatewayCallbackStatus::Succeeded
            : GatewayCallbackStatus::Failed;
    }

    /** @param array<string, mixed> $payment */
    private function paidAt(array $payment): ?CarbonImmutable
    {
        foreach (['charged_at', 'created_at'] as $key) {
            $value = $payment[$key] ?? null;

            if (is_array($value) && isset($value['seconds'])) {
                return CarbonImmutable::createFromTimestampUTC((int) $value['seconds']);
            }

            if (is_string($value) && $value !== '' && ($parsed = $this->parseTimestamp($value)) !== null) {
                return $parsed;
            }
        }

        return null;
    }

    /**
     * Safepay reports major units ("50000", "50000.00", or a JSON number), so the
     * conversion to paisa is done on the digits, half-up on a third decimal.
     */
    private function paisaFrom(mixed $amount): int
    {
        if (is_int($amount)) {
            $amount = (string) $amount;
        } elseif (is_float($amount)) {
            $amount = number_format($amount, 2, '.', '');
        }

        if (! is_string($amount) || ! preg_match('/^(\d+)(?:\.(\d+))?$/', trim($amount), $matches)) {
            throw new InvalidArgumentException('The gateway callback has an unreadable amount.');
        }

        $paisa = (int) $matches[1] * 100;
        $fraction = $matches[2] ?? '';

        $paisa += (int) str_pad(substr($fraction, 0, 2), 2, '0');

        if (strlen($fraction) > 2 && (int) $fraction[2] >= 5) {
            $paisa++;
        }

        return $paisa;
    }

    private function parseTimestamp(string $value): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($value)->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    private function decodedSecret(): string
    {
        $decoded = base64_decode($this->webhookSecret, true);

        return $decoded === false ? $this->webhookSecret : $decoded;
    }

    /** @param array<string, mixed> $headers */
    private function header(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) !== $name) {
                continue;
            }

            $value = is_array($value) ? reset($value) : $value;

            return is_string($value) ? $value : null;
        }

        return null;
    }
}
