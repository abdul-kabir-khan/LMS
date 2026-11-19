<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Filament\Resources\Applications\Pages;

use App\Modules\Admissions\Filament\Resources\Applications\ApplicationResource;
use Filament\Resources\Pages\ListRecords;

class ListApplications extends ListRecords
{
    protected static string $resource = ApplicationResource::class;

    /** Applications arrive through the public form; officers never create one. */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
