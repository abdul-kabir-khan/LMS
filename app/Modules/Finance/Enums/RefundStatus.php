<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Lifecycle of a refund (DATA_MODEL.md §3.5, FR-FIN-08).
 *
 * A refund is requested by one member of staff and approved by a different one;
 * only an approved refund posts ledger entries and issues a credit receipt.
 */
enum RefundStatus: string implements HasLabel
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function isPending(): bool
    {
        return $this === self::Requested;
    }

    public function getLabel(): string
    {
        return (string) __('finance.refund.statuses.'.$this->value);
    }
}
