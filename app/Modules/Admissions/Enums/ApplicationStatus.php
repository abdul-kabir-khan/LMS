<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Where an application sits in the admissions funnel (DATA_MODEL.md §3.2).
 *
 * The whole machine is declared here even though this slice only writes
 * `submitted`: the review queue and offers move an application through the
 * other states, and a status list that changes shape later would rewrite
 * stored values.
 */
enum ApplicationStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case OfferIssued = 'offer_issued';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Expired = 'expired';
    case Converted = 'converted';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => __('admissions.application_status.draft'),
            self::Submitted => __('admissions.application_status.submitted'),
            self::UnderReview => __('admissions.application_status.under_review'),
            self::Approved => __('admissions.application_status.approved'),
            self::Rejected => __('admissions.application_status.rejected'),
            self::OfferIssued => __('admissions.application_status.offer_issued'),
            self::Accepted => __('admissions.application_status.accepted'),
            self::Declined => __('admissions.application_status.declined'),
            self::Expired => __('admissions.application_status.expired'),
            self::Converted => __('admissions.application_status.converted'),
        };
    }
}
