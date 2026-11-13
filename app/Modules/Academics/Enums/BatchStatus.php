<?php

declare(strict_types=1);

namespace App\Modules\Academics\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum BatchStatus: string implements HasColor, HasLabel
{
    case Planned = 'planned';
    case Active = 'active';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planned => __('academics.batch_status.planned'),
            self::Active => __('academics.batch_status.active'),
            self::Completed => __('academics.batch_status.completed'),
            self::Cancelled => __('academics.batch_status.cancelled'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Planned => 'gray',
            self::Active => 'success',
            self::Completed => 'info',
            self::Cancelled => 'danger',
        };
    }
}
