<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Refunds\Tables;

use App\Modules\Finance\Enums\RefundStatus;
use App\Modules\Finance\Models\Refund;
use App\Modules\Finance\Services\FinanceService;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;

class RefundsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('payment.invoice.number')
                    ->label(__('finance.refund.invoice'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('student_name')
                    ->label(__('finance.refund.student'))
                    ->state(fn (Refund $record): string => $record->payment?->invoice?->enrollment?->student?->fullName() ?? ''),

                TextColumn::make('amount_paisa')
                    ->label(__('finance.invoice.amount'))
                    ->formatStateUsing(fn (int $state): string => Money::fromPaisa($state)->format())
                    ->sortable()
                    ->alignEnd(),

                TextColumn::make('reason')
                    ->label(__('finance.refund.reason'))
                    ->limit(60)
                    ->toggleable(),

                TextColumn::make('status')
                    ->label(__('finance.refund.status'))
                    ->badge()
                    ->sortable(),

                TextColumn::make('requester.name')
                    ->label(__('finance.refund.requested_by'))
                    ->toggleable(),

                TextColumn::make('approver.name')
                    ->label(__('finance.refund.approved_by'))
                    ->placeholder(__('finance.refund.pending'))
                    ->toggleable(),

                TextColumn::make('processed_at')
                    ->label(__('finance.refund.processed_at'))
                    ->dateTime()
                    ->placeholder(__('finance.refund.pending'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label(__('platform.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('finance.refund.status'))
                    ->options(RefundStatus::class),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                self::approveAction(),
                self::rejectAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([]),
            ]);
    }

    private static function approveAction(): Action
    {
        return Action::make('approve')
            ->label(__('finance.refund.approve'))
            ->icon('heroicon-o-check-circle')
            ->requiresConfirmation()
            ->visible(fn (Refund $record): bool => $record->isPending()
                && auth()->user()?->can('approveRefund', $record) === true)
            ->action(function (Refund $record): void {
                Gate::authorize('approveRefund', $record);

                try {
                    app(FinanceService::class)->approveRefund(
                        $record,
                        auth()->user() ?? throw new \RuntimeException('No authenticated actor.'),
                    );

                    Notification::make()
                        ->success()
                        ->title(__('finance.refund.approved'))
                        ->send();
                } catch (\Throwable $exception) {
                    Notification::make()
                        ->danger()
                        ->title($exception->getMessage())
                        ->send();
                }
            });
    }

    private static function rejectAction(): Action
    {
        return Action::make('reject')
            ->label(__('finance.refund.reject'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (Refund $record): bool => $record->isPending()
                && auth()->user()?->can('approveRefund', $record) === true)
            ->action(function (Refund $record): void {
                Gate::authorize('approveRefund', $record);

                try {
                    app(FinanceService::class)->rejectRefund(
                        $record,
                        auth()->user() ?? throw new \RuntimeException('No authenticated actor.'),
                    );

                    Notification::make()
                        ->success()
                        ->title(__('finance.refund.rejected'))
                        ->send();
                } catch (\Throwable $exception) {
                    Notification::make()
                        ->danger()
                        ->title($exception->getMessage())
                        ->send();
                }
            });
    }
}
