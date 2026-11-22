<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Receipts\Tables;

use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Services\ReceiptDownloadLinks;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ReceiptsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')
                    ->label(__('finance.receipt.number'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('payment.invoice.number')
                    ->label(__('finance.receipt.invoice'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('payment.invoice.enrollment.student.student_no')
                    ->label(__('finance.invoice.student_no'))
                    ->searchable(),

                TextColumn::make('payment.invoice.enrollment.student.fullName')
                    ->label(__('academics.student.full_name'))
                    ->state(fn (Receipt $record): string => $record->payment?->invoice?->enrollment?->student?->fullName() ?? '')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('payment.amount_paisa')
                    ->label(__('finance.receipt.amount'))
                    ->formatStateUsing(fn (int $state): string => Money::fromPaisa($state)->format())
                    ->alignEnd(),

                TextColumn::make('payment.method')
                    ->label(__('finance.payment.method'))
                    ->badge(),

                TextColumn::make('issued_at')
                    ->label(__('finance.receipt.issued_at'))
                    ->date()
                    ->sortable(),

                TextColumn::make('branch.name')
                    ->label(__('platform.branch.label'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('issued_at', 'desc')
            ->recordActions([
                self::downloadAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([]),
            ]);
    }

    private static function downloadAction(): Action
    {
        return Action::make('download')
            ->label(__('finance.receipt.download'))
            ->icon('heroicon-o-arrow-down-tray')
            ->visible(fn (Receipt $record): bool => $record->pdf_file_id !== null
                && auth()->user()?->can('view', $record) === true)
            ->url(fn (Receipt $record): string => app(ReceiptDownloadLinks::class)->for($record))
            ->openUrlInNewTab();
    }
}
