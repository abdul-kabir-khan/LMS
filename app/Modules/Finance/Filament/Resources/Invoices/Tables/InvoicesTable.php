<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Invoices\Tables;

use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Models\Invoice;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class InvoicesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')
                    ->label(__('finance.invoice.number'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('enrollment.student.student_no')
                    ->label(__('finance.invoice.student_no'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('enrollment.student.fullName')
                    ->label(__('academics.student.full_name'))
                    ->state(fn (Invoice $record): string => $record->enrollment?->student?->fullName() ?? '')
                    ->searchable(['first_name', 'last_name'])
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('amount_paisa')
                    ->label(__('finance.invoice.amount'))
                    ->formatStateUsing(fn (int $state): string => Money::fromPaisa($state)->format())
                    ->sortable()
                    ->alignEnd(),

                TextColumn::make('status')
                    ->label(__('finance.invoice.status'))
                    ->badge()
                    ->sortable(),

                TextColumn::make('issued_at')
                    ->label(__('finance.invoice.issued_at'))
                    ->date()
                    ->sortable(),

                TextColumn::make('due_date')
                    ->label(__('finance.invoice.due_date'))
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('branch.name')
                    ->label(__('platform.branch.label'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('finance.invoice.status'))
                    ->options(InvoiceStatus::class),
            ])
            ->defaultSort('issued_at', 'desc')
            ->recordActions([
                EditAction::make()
                    ->visible(fn (Invoice $record): bool => $record->status === InvoiceStatus::Issued),
                self::voidAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([]),
            ]);
    }

    private static function voidAction(): Action
    {
        return Action::make('void')
            ->label(__('finance.invoice.void'))
            ->icon('heroicon-o-ban')
            ->visible(fn (Invoice $record): bool => $record->status === InvoiceStatus::Issued
                && auth()->user()?->can('void', $record) === true)
            ->action(function (Invoice $record): void {
                Gate::authorize('void', $record);

                // visible() only hides the button; a crafted request can still mount
                // the action, so the status must be re-checked before writing.
                if ($record->status !== InvoiceStatus::Issued) {
                    Notification::make()
                        ->danger()
                        ->title(__('finance.invoice.not_voidable'))
                        ->send();

                    return;
                }

                $record->forceFill(['status' => InvoiceStatus::Void])->save();

                Notification::make()
                    ->success()
                    ->title(__('finance.invoice.voided'))
                    ->send();
            });
    }
}
