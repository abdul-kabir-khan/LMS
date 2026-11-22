<?php

declare(strict_types=1);

namespace App\Modules\Finance\Gateways;

use App\Modules\Finance\Enums\GatewayCallbackStatus;
use Carbon\CarbonImmutable;

/**
 * A callback parsed into the facts the IMS will act on (ADR-013).
 *
 * The provider's transaction id is the idempotency key: the same callback may
 * arrive any number of times and must only ever be credited once.
 */
final readonly class GatewayCallback
{
    public function __construct(
        public string $eventId,
        public string $transactionId,
        public string $invoiceNumber,
        public int $amountPaisa,
        public GatewayCallbackStatus $status,
        public CarbonImmutable $paidAt,
    ) {}
}
