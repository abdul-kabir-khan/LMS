<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The two ways an application can be decided (DATA_MODEL.md §3.2).
 *
 * Kept separate from `ApplicationStatus`: an outcome is what an officer chooses,
 * while a status is where the application then sits. The mapping between them
 * lives here so a caller cannot invent a third outcome that has no status.
 */
enum DecisionOutcome: string implements HasLabel
{
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::Approved => __('admissions.decision_outcome.approved'),
            self::Rejected => __('admissions.decision_outcome.rejected'),
        };
    }

    /** The status a decided application moves to. */
    public function applicationStatus(): ApplicationStatus
    {
        return match ($this) {
            self::Approved => ApplicationStatus::Approved,
            self::Rejected => ApplicationStatus::Rejected,
        };
    }
}
