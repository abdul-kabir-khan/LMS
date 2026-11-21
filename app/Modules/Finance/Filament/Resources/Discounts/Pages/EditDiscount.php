<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Discounts\Pages;

use App\Modules\Finance\Filament\Resources\Discounts\DiscountResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditDiscount extends EditRecord
{
    protected static string $resource = DiscountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->disabled(),
        ];
    }
}
