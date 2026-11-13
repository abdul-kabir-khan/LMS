<?php

declare(strict_types=1);

namespace App\Modules\Students\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * The kinds of document a student record holds. Kept as an enum rather than a
 * reference table: the set changes with the admission form, not per branch.
 */
enum DocumentType: string implements HasColor, HasLabel
{
    case Cnic = 'cnic';
    case Photo = 'photo';
    case Transcript = 'transcript';
    case Certificate = 'certificate';
    case Domicile = 'domicile';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cnic => __('academics.document_type.cnic'),
            self::Photo => __('academics.document_type.photo'),
            self::Transcript => __('academics.document_type.transcript'),
            self::Certificate => __('academics.document_type.certificate'),
            self::Domicile => __('academics.document_type.domicile'),
            self::Other => __('academics.document_type.other'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Cnic => 'primary',
            self::Photo => 'info',
            self::Transcript => 'success',
            self::Certificate => 'warning',
            self::Domicile => 'gray',
            self::Other => 'gray',
        };
    }
}
