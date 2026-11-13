<?php

declare(strict_types=1);

namespace App\Modules\Academics\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * `Held` is the status attendance percentages count against: a scheduled
 * session that never happened must not lower a student's percentage.
 */
enum SessionStatus: string implements HasColor, HasLabel
{
    case Scheduled = 'scheduled';
    case Held = 'held';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Scheduled => __('academics.session_status.scheduled'),
            self::Held => __('academics.session_status.held'),
            self::Cancelled => __('academics.session_status.cancelled'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Scheduled => 'gray',
            self::Held => 'success',
            self::Cancelled => 'danger',
        };
    }
}
