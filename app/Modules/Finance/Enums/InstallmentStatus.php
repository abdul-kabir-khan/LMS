<?php

declare(strict_types=1);

namespace App\Modules\Finance\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Stored settlement state of one scheduled installment.
 *
 * "Overdue" is deliberately not a case: it is a function of the due date and
 * today's date, so storing it would need a job to keep it true. Ask the model
 * (`isOverdue()`) instead.
 */
enum InstallmentStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Partial = 'partial';
    case Paid = 'paid';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => __('finance.installment_status.pending'),
            self::Partial => __('finance.installment_status.partial'),
            self::Paid => __('finance.installment_status.paid'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Partial => 'info',
            self::Paid => 'success',
        };
    }

    public function isPaid(): bool
    {
        return $this === self::Paid;
    }
}
