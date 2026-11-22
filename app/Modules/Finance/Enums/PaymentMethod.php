<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How money reached the institute: collected by staff, or confirmed by a payment
 * provider's callback (ADR-013).
 */
enum PaymentMethod: string implements HasLabel
{
    case Cash = 'cash';
    case Bank = 'bank';
    case Gateway = 'gateway';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cash => __('finance.payment_method.cash'),
            self::Bank => __('finance.payment_method.bank'),
            self::Gateway => __('finance.payment_method.gateway'),
        };
    }
}
