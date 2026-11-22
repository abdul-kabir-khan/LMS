<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Invoices\Schemas;

use App\Modules\Finance\Enums\InvoiceStatus;
use App\Support\Money;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class InvoiceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                DatePicker::make('issued_at')
                    ->label(__('finance.invoice.issued_at'))
                    ->required(),

                DatePicker::make('due_date')
                    ->label(__('finance.invoice.due_date'))
                    ->required(),

                // The total is derived from the fee assignment, so the form shows
                // it but never writes it back: readOnly() only stops edits in the
                // browser, while dehydrated(false) keeps it out of the saved data.
                TextInput::make('amount_paisa')
                    ->label(__('finance.invoice.amount'))
                    ->numeric()
                    ->readOnly()
                    ->dehydrated(false)
                    ->formatStateUsing(fn (int $state): string => Money::fromPaisa($state)->toDecimalString())
                    ->helperText(__('finance.invoice.amount_hint')),

                Select::make('status')
                    ->label(__('finance.invoice.status'))
                    ->options(InvoiceStatus::class)
                    ->required(),
            ]);
    }
}
