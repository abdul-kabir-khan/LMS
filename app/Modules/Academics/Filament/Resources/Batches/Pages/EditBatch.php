<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Batches\Pages;

use App\Modules\Academics\Filament\Resources\Batches\BatchResource;
use App\Modules\Platform\Filament\Concerns\KeepsBranchOnSave;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBatch extends EditRecord
{
    use KeepsBranchOnSave;

    protected static string $resource = BatchResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
