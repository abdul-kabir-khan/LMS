<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum InvoiceStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Issued = 'issued';
    case Paid = 'paid';
    case Void = 'void';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => __('finance.invoice_status.draft'),
            self::Issued => __('finance.invoice_status.issued'),
            self::Paid => __('finance.invoice_status.paid'),
            self::Void => __('finance.invoice_status.void'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Issued => 'warning',
            self::Paid => 'success',
            self::Void => 'danger',
        };
    }

    public function isSettled(): bool
    {
        return $this === self::Paid || $this === self::Void;
    }
}
