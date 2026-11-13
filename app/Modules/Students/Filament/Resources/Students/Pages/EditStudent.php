<?php

declare(strict_types=1);

namespace App\Modules\Students\Filament\Resources\Students\Pages;

use App\Modules\Platform\Filament\Concerns\KeepsBranchOnSave;
use App\Modules\Students\Filament\Resources\Students\StudentResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditStudent extends EditRecord
{
    use KeepsBranchOnSave;

    protected static string $resource = StudentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
