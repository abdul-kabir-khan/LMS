<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum DiscountStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => __('finance.discount_status.pending'),
            self::Approved => __('finance.discount_status.approved'),
            self::Rejected => __('finance.discount_status.rejected'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
        };
    }

    public function isDecided(): bool
    {
        return $this !== self::Pending;
    }
}
