<?php

declare(strict_types=1);

namespace App\Modules\Academics\Enums;

enum AttendanceStatus: string
{
    case Present = 'present';
    case Absent = 'absent';
    case Late = 'late';
    case Excused = 'excused';

    public function label(): string
    {
        return __('attendance.'.$this->value);
    }
}
