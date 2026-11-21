<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

use Filament\Support\Contracts\HasLabel;

enum DiscountType: string implements HasLabel
{
    case Fixed = 'fixed';
    case Percent = 'percent';

    public function getLabel(): string
    {
        return match ($this) {
            self::Fixed => __('finance.discount_type.fixed'),
            self::Percent => __('finance.discount_type.percent'),
        };
    }
}
