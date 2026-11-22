<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Discounts\Tables;

use App\Modules\Finance\Actions\ApproveDiscountAction;
use App\Modules\Finance\Actions\RejectDiscountAction;
use App\Modules\Finance\Enums\DiscountStatus;
use App\Modules\Finance\Models\Discount;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class DiscountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('enrollment.student.student_no')
                    ->label(__('finance.discount.student_no'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('enrollment.student.fullName')
                    ->label(__('academics.student.full_name'))
                    ->state(fn (Discount $record): string => $record->enrollment?->student?->fullName() ?? '')
                    ->searchable(['first_name', 'last_name'])
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('enrollment.batch.code')
                    ->label(__('academics.batch.code'))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('type')
                    ->label(__('finance.discount.type'))
                    ->badge()
                    ->sortable(),

                TextColumn::make('value_paisa')
                    ->label(__('finance.discount.value'))
                    ->formatStateUsing(fn (int $state, Discount $record): string => $record->isPercent()
                        ? __('finance.discount.percent_amount', ['value' => self::formatPercent($state)])
                        : Money::fromPaisa($state)->format())
                    ->sortable()
                    ->alignEnd(),

                TextColumn::make('status')
                    ->label(__('finance.discount.status'))
                    ->badge()
                    ->sortable(),

                TextColumn::make('reason')
                    ->label(__('finance.discount.reason'))
                    ->limit(60)
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('requested_by.name')
                    ->label(__('finance.discount.requested_by'))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('approver.name')
                    ->label(__('finance.discount.approved_by'))
                    ->placeholder(__('finance.discount.pending'))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('created_at')
                    ->label(__('platform.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('finance.discount.status'))
                    ->options(DiscountStatus::class),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                EditAction::make()->disabled(),
                self::approveAction(),
                self::rejectAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([]),
            ]);
    }

    /**
     * Render a percentage held in paisa (1000 == 10.00%) as "10%" or "7.5%".
     *
     * A percentage is a ratio, not money, so it is shown as a percent rather
     * than as a rupee amount.
     */
    private static function formatPercent(int $valuePaisa): string
    {
        $whole = intdiv($valuePaisa, 100);
        $fraction = $valuePaisa % 100;

        if ($fraction === 0) {
            return (string) $whole;
        }

        return $whole.'.'.rtrim(str_pad((string) $fraction, 2, '0', STR_PAD_LEFT), '0');
    }

    private static function approveAction(): Action
    {
        return Action::make('approve')
            ->label(__('finance.discount.approve'))
            ->icon('heroicon-o-check-circle')
            ->visible(fn (Discount $record): bool => $record->status === DiscountStatus::Pending && auth()->user()?->can('finance.discount.approve'))
            ->action(function (Discount $record): void {
                try {
                    app(ApproveDiscountAction::class)->handle($record, auth()->user() ?? throw new \RuntimeException('No authenticated actor.'));

                    Notification::make()
                        ->success()
                        ->title(__('finance.discount.approved'))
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
            ->label(__('finance.discount.reject'))
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->visible(fn (Discount $record): bool => $record->status === DiscountStatus::Pending && auth()->user()?->can('finance.discount.approve'))
            ->action(function (array $data, Discount $record): void {
                try {
                    app(RejectDiscountAction::class)->handle(
                        $record,
                        auth()->user() ?? throw new \RuntimeException('No authenticated actor.'),
                        $data['rejection_note'] ?? '',
                    );

                    Notification::make()
                        ->success()
                        ->title(__('finance.discount.rejected'))
                        ->send();
                } catch (\Throwable $exception) {
                    Notification::make()
                        ->danger()
                        ->title($exception->getMessage())
                        ->send();
                }
            })
            ->form([
                Textarea::make('rejection_note')
                    ->label(__('finance.discount.rejection_note'))
                    ->rows(2)
                    ->required()
                    ->maxLength(500),
            ]);
    }
}
