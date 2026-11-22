<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Receipts\Pages;

use App\Modules\Finance\Filament\Resources\Receipts\ReceiptResource;
use Filament\Resources\Pages\ListRecords;

class ListReceipts extends ListRecords
{
    protected static string $resource = ReceiptResource::class;
}
