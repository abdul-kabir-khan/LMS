<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Resources\Users\Pages;

use App\Modules\Platform\Filament\Concerns\KeepsBranchOnSave;
use App\Modules\Platform\Filament\Resources\Users\UserResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    use KeepsBranchOnSave;

    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
