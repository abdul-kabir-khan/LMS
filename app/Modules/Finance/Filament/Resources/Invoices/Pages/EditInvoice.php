<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Invoices\Pages;

use App\Modules\Finance\Filament\Resources\Invoices\InvoiceResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditInvoice extends EditRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Invoices are financial history; they are voided, never deleted.
            DeleteAction::make()->disabled(),
        ];
    }
}
