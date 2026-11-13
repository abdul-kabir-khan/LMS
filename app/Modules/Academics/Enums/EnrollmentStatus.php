<?php

declare(strict_types=1);

namespace App\Modules\Academics\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum EnrollmentStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case Completed = 'completed';
    case Withdrawn = 'withdrawn';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => __('academics.enrollment_status.active'),
            self::Completed => __('academics.enrollment_status.completed'),
            self::Withdrawn => __('academics.enrollment_status.withdrawn'),
            self::Cancelled => __('academics.enrollment_status.cancelled'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Completed => 'info',
            self::Withdrawn => 'gray',
            self::Cancelled => 'danger',
        };
    }

    /** Only an active enrollment occupies a seat. */
    public function occupiesSeat(): bool
    {
        return $this === self::Active;
    }
}
