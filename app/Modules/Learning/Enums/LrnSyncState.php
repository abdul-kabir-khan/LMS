<?php

declare(strict_types=1);

namespace App\Modules\Learning\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * How far one person or one enrolment has got towards learning in Moodle.
 *
 * The order is the order the work happens in: the course is claimed, the
 * student is provisioned, the enrolment is pushed, and progress is pulled. A
 * staff member who sees `NotMapped` knows the fix is a course claim, not a
 * retry — the state names the blocker, not just "out of sync".
 */
enum LrnSyncState: string implements HasColor, HasLabel
{
    /** The student or enrolment is in Moodle and progress is current. */
    case Synced = 'synced';

    /** The mapping exists, but nothing has confirmed the push yet. */
    case Pending = 'pending';

    /** The student has no Moodle account, so there is nowhere to enrol them. */
    case NotProvisioned = 'not_provisioned';

    /** The course behind this enrolment claims no Moodle course. */
    case NotMapped = 'not_mapped';

    /** The enrolment ended, so access was (or is being) removed. */
    case Revoked = 'revoked';

    public function getLabel(): string
    {
        return __('learning.sync.state.'.$this->value);
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Synced => 'success',
            self::Pending => 'warning',
            self::NotProvisioned => 'danger',
            self::NotMapped => 'gray',
            self::Revoked => 'info',
        };
    }
}
