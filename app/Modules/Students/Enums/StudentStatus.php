<?php

declare(strict_types=1);

namespace App\Modules\Students\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * The student lifecycle (DATA_MODEL.md §3.3). Transitions are explicit: a
 * status is never written free-form, because a wrong status changes whether a
 * certificate or invoice may be issued.
 */
enum StudentStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case OnHold = 'on_hold';
    case Graduated = 'graduated';
    case Withdrawn = 'withdrawn';
    case Dismissed = 'dismissed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => __('academics.student_status.active'),
            self::OnHold => __('academics.student_status.on_hold'),
            self::Graduated => __('academics.student_status.graduated'),
            self::Withdrawn => __('academics.student_status.withdrawn'),
            self::Dismissed => __('academics.student_status.dismissed'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::OnHold => 'warning',
            self::Graduated => 'info',
            self::Withdrawn => 'gray',
            self::Dismissed => 'danger',
        };
    }

    /**
     * `graduated` is terminal: a graduate who returns is admitted again as a new
     * record.
     *
     * `withdrawn` and `dismissed` may move back to `active`. A reinstatement
     * keeps the same record, with its enrolments, invoices and history, and
     * clears the Moodle suspension — otherwise the student comes back and the
     * account stays blocked.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Active => [self::OnHold, self::Graduated, self::Withdrawn, self::Dismissed],
            self::OnHold => [self::Active, self::Withdrawn, self::Dismissed],
            self::Withdrawn, self::Dismissed => [self::Active],
            self::Graduated => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return $target === $this || in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * Options for a status select: the current status plus everything reachable
     * from it, so an impossible move cannot be picked in the first place.
     *
     * @return array<string, string>
     */
    public static function optionsFrom(?self $current): array
    {
        $current ??= self::Active;

        $options = [];

        foreach ([$current, ...$current->allowedTransitions()] as $status) {
            $options[$status->value] = $status->getLabel();
        }

        return $options;
    }
}
