<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Why an application was approved or rejected (DATA_MODEL.md §3.2).
 *
 * Every reason belongs to exactly one outcome, so an approval cannot carry a
 * rejection reason: the review form offers only the reasons that fit the chosen
 * decision, and the action refuses a mismatched pair. Reason codes are stable
 * strings, because they are quoted back in the applicant's email and reports.
 */
enum DecisionReason: string implements HasLabel
{
    case MeetsRequirements = 'meets_requirements';
    case DocumentsIncomplete = 'documents_incomplete';
    case NotEligible = 'not_eligible';
    case CourseFull = 'course_full';
    case DuplicateApplication = 'duplicate_application';

    public function getLabel(): string
    {
        return match ($this) {
            self::MeetsRequirements => __('admissions.decision_reason.meets_requirements'),
            self::DocumentsIncomplete => __('admissions.decision_reason.documents_incomplete'),
            self::NotEligible => __('admissions.decision_reason.not_eligible'),
            self::CourseFull => __('admissions.decision_reason.course_full'),
            self::DuplicateApplication => __('admissions.decision_reason.duplicate_application'),
        };
    }

    public function outcome(): DecisionOutcome
    {
        return match ($this) {
            self::MeetsRequirements => DecisionOutcome::Approved,
            default => DecisionOutcome::Rejected,
        };
    }

    /**
     * Options for the review form, scoped to the decision being recorded.
     *
     * @return array<string, string>
     */
    public static function optionsFor(?DecisionOutcome $outcome): array
    {
        $options = [];

        foreach (self::cases() as $reason) {
            if ($outcome !== null && $reason->outcome() === $outcome) {
                $options[$reason->value] = $reason->getLabel();
            }
        }

        return $options;
    }
}
