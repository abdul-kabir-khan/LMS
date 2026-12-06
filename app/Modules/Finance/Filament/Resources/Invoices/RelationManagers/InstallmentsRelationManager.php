<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Invoices\RelationManagers;

use App\Modules\Finance\Models\Installment;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * The invoice's payment schedule.
 *
 * Read-only on purpose: the schedule is derived when the invoice is issued and
 * settled by recorded payments, so editing a row here would let the visible plan
 * drift from the money actually taken.
 */
class InstallmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'installments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('finance.installment.plural');
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sequence')
                    ->label(__('finance.installment.sequence'))
                    ->sortable(),

                TextColumn::make('due_date')
                    ->label(__('finance.installment.due_date'))
                    ->date()
                    ->sortable(),

                TextColumn::make('amount_paisa')
                    ->label(__('finance.installment.amount'))
                    ->formatStateUsing(fn (int $state): string => Money::fromPaisa($state)->format())
                    ->alignEnd(),

                TextColumn::make('paid_paisa')
                    ->label(__('finance.installment.paid'))
                    ->formatStateUsing(fn (int $state): string => Money::fromPaisa($state)->format())
                    ->alignEnd(),

                TextColumn::make('outstanding')
                    ->label(__('finance.installment.outstanding'))
                    ->state(fn (Installment $record): string => $record->outstanding()->format())
                    ->alignEnd(),

                TextColumn::make('status')
                    ->label(__('finance.installment.status'))
                    ->badge(),
            ])
            ->defaultSort('sequence')
            ->recordActions([])
            ->toolbarActions([]);
    }
}
