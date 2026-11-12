<?php

declare(strict_types=1);

namespace App\Modules\Academics\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How a course is delivered. Stored as a short string so adding a mode later is
 * a data decision, not a migration of a database enum type.
 */
enum CourseMode: string implements HasLabel
{
    case Online = 'online';
    case Physical = 'physical';
    case Hybrid = 'hybrid';

    public function getLabel(): string
    {
        return match ($this) {
            self::Online => __('academics.mode.online'),
            self::Physical => __('academics.mode.physical'),
            self::Hybrid => __('academics.mode.hybrid'),
        };
    }
}
