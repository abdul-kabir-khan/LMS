<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The documents an application collects (FR-ADM-03).
 *
 * Deliberately separate from the student `DocumentType`: referrals and domicile
 * certificates are student-record documents, while admissions asks for three
 * specific proofs at application time.
 */
enum ApplicationDocumentType: string implements HasLabel
{
    case Photo = 'photo';
    case Cnic = 'cnic';
    case Transcript = 'transcript';

    public function getLabel(): string
    {
        return match ($this) {
            self::Photo => __('admissions.application_document_type.photo'),
            self::Cnic => __('admissions.application_document_type.cnic'),
            self::Transcript => __('admissions.application_document_type.transcript'),
        };
    }
}
