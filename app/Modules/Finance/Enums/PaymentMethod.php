<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How money reached the institute. Gateway payments are added with their adapter
 * slice (ADR-013); this slice records offline collections only.
 */
enum PaymentMethod: string implements HasLabel
{
    case Cash = 'cash';
    case Bank = 'bank';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cash => __('finance.payment_method.cash'),
            self::Bank => __('finance.payment_method.bank'),
        };
    }
}
