<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Filament\Resources\Applications\Pages;

use App\Modules\Admissions\Filament\Resources\Applications\Actions\IssueOfferAction;
use App\Modules\Admissions\Filament\Resources\Applications\Actions\RecordDecisionAction;
use App\Modules\Admissions\Filament\Resources\Applications\ApplicationResource;
use Filament\Resources\Pages\ViewRecord;

class ViewApplication extends ViewRecord
{
    protected static string $resource = ApplicationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            RecordDecisionAction::make(),
            IssueOfferAction::make(),
        ];
    }
}
