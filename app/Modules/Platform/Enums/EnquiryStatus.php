<?php

declare(strict_types=1);

namespace App\Modules\Platform\Enums;

/**
 * Status for enquiry records (FR-WEB-05).
 */
enum EnquiryStatus: string
{
    case New = 'new';
    case Replied = 'replied';
    case Resolved = 'resolved';
}
