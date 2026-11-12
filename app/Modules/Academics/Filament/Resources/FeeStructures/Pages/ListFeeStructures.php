<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\FeeStructures\Pages;

use App\Modules\Academics\Filament\Resources\FeeStructures\FeeStructureResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFeeStructures extends ListRecords
{
    protected static string $resource = FeeStructureResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('academics.fee_structure.label')),
        ];
    }
}
