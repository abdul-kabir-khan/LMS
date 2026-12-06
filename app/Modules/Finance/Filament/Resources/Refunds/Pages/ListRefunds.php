<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Refunds\Pages;

use App\Modules\Finance\Filament\Resources\Refunds\RefundResource;
use Filament\Resources\Pages\ListRecords;

class ListRefunds extends ListRecords
{
    protected static string $resource = RefundResource::class;
}
