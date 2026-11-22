<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

/**
 * Lifecycle of a stored inbound callback. The row is written before any money
 * moves, so a delivery that was refused can still be audited afterwards.
 */
enum WebhookEventStatus: string
{
    case Received = 'received';
    case Processed = 'processed';
    case Ignored = 'ignored';
    case Invalid = 'invalid';
    case Failed = 'failed';
}
