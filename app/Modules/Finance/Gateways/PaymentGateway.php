<?php

declare(strict_types=1);

namespace App\Modules\Finance\Gateways;

/**
 * One payment provider behind a single contract (ADR-013).
 *
 * A verified callback never writes a payment here: it is verified, parsed into a
 * GatewayCallback, and handed to the idempotent ApplyGatewayPayment command, so
 * every provider reaches the ledger through the same audited path.
 */
interface PaymentGateway
{
    /** Stable provider key recorded on webhook events and payments. */
    public function name(): string;

    /**
     * Verify that the callback really came from the provider.
     *
     * @param  array<string, mixed>  $headers
     */
    public function verifySignature(string $payload, array $headers): bool;

    /**
     * @throws \InvalidArgumentException when the payload is unreadable
     */
    public function parseCallback(string $payload): GatewayCallback;
}
