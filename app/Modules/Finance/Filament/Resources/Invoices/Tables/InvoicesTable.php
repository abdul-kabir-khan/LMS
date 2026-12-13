<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Invoices\Tables;

use App\Modules\Finance\Actions\RecordPaymentAction;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Enums\PaymentMethod;
use App\Modules\Finance\Models\Installment;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Services\FinanceService;
use App\Support\Money;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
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

                TextColumn::make('paid_paisa')
                    ->label(__('finance.invoice.paid'))
                    ->state(fn (Invoice $record): string => $record->paid()->format())
                    ->alignEnd(),

                TextColumn::make('outstanding')
                    ->label(__('finance.invoice.outstanding'))
                    ->state(fn (Invoice $record): string => $record->outstanding()->format())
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

                // The invoice's due date is the final installment's date, so staff
                // need the next collection separately.
                TextColumn::make('next_due')
                    ->label(__('finance.invoice.next_due'))
                    ->state(function (Invoice $record): string {
                        $next = $record->nextDueInstallment();

                        if (! $next instanceof Installment) {
                            return '—';
                        }

                        return $next->due_date->toDateString().' · '.$next->outstanding()->format();
                    }),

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
                self::recordPaymentAction(),
                self::requestRefundAction(),
                self::issueReceiptAction(),
                self::voidAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([]),
            ]);
    }

    private static function recordPaymentAction(): Action
    {
        return Action::make('recordPayment')
            ->label(__('finance.payment.record'))
            ->icon('heroicon-o-banknotes')
            ->visible(fn (Invoice $record): bool => $record->status === InvoiceStatus::Issued
                && auth()->user()?->can('recordPayment', $record) === true)
            ->form(fn (Invoice $record): array => [
                TextInput::make('amount_rupees')
                    ->label(__('finance.payment.amount'))
                    ->numeric()
                    ->required()
                    ->helperText(__('finance.payment.outstanding_hint', ['amount' => $record->outstanding()->format()])),

                Select::make('method')
                    ->label(__('finance.payment.method'))
                    ->options([
                        PaymentMethod::Cash->value => PaymentMethod::Cash->getLabel(),
                        PaymentMethod::Bank->value => PaymentMethod::Bank->getLabel(),
                    ])
                    ->in([PaymentMethod::Cash->value, PaymentMethod::Bank->value])
                    ->default(PaymentMethod::Cash->value)
                    ->required(),

                DatePicker::make('paid_at')
                    ->label(__('finance.payment.paid_at'))
                    ->default(now())
                    ->required(),

                TextInput::make('reference')
                    ->label(__('finance.payment.reference'))
                    ->required()
                    ->maxLength(120),
            ])
            ->action(function (array $data, Invoice $record): void {
                Gate::authorize('recordPayment', $record);

                try {
                    $payment = app(RecordPaymentAction::class)->handle(
                        $record,
                        Money::fromRupees((string) $data['amount_rupees'])->toPaisa(),
                        PaymentMethod::from((string) $data['method']),
                        auth()->user() ?? throw new \RuntimeException('No authenticated actor.'),
                        Carbon::parse((string) $data['paid_at']),
                        (string) $data['reference'],
                    );

                    Notification::make()
                        ->success()
                        ->title(__('finance.payment.recorded', ['amount' => $payment->amount()->format()]))
                        ->send();
                } catch (\InvalidArgumentException $exception) {
                    Notification::make()
                        ->danger()
                        ->title($exception->getMessage())
                        ->send();
                }
            });
    }

    /**
     * Request a refund on one of the invoice's payments (FR-FIN-08).
     *
     * The refund names a payment, never the invoice as a whole: an instalment
     * invoice has several, and the credit note must say which one came back. The
     * request itself posts nothing — a second person approves it on the refunds
     * page.
     */
    private static function requestRefundAction(): Action
    {
        return Action::make('requestRefund')
            ->label(__('finance.refund.request'))
            ->icon('heroicon-o-arrow-uturn-left')
            ->visible(fn (Invoice $record): bool => $record->status === InvoiceStatus::Paid
                && $record->payments()->exists()
                && auth()->user()?->can('finance.refund.request') === true)
            ->form(fn (Invoice $record): array => [
                Select::make('payment_id')
                    ->label(__('finance.refund.payment'))
                    ->options(fn (): array => $record->payments()->get()
                        ->mapWithKeys(fn (Payment $payment): array => [
                            $payment->id => $payment->reference.' · '.$payment->amount()->format(),
                        ])->all())
                    ->required(),

                TextInput::make('amount_rupees')
                    ->label(__('finance.refund.amount'))
                    ->numeric()
                    ->required()
                    ->helperText(__('finance.refund.amount_hint', ['amount' => $record->paid()->format()])),

                TextInput::make('reason')
                    ->label(__('finance.refund.reason'))
                    ->required()
                    ->maxLength(255),
            ])
            ->action(function (array $data, Invoice $record): void {
                try {
                    $payment = $record->payments()->findOrFail($data['payment_id']);

                    $refund = app(FinanceService::class)->requestRefund(
                        $payment,
                        Money::fromRupees((string) $data['amount_rupees'])->toPaisa(),
                        (string) $data['reason'],
                        auth()->user() ?? throw new \RuntimeException('No authenticated actor.'),
                    );

                    Notification::make()
                        ->success()
                        ->title(__('finance.refund.requested', ['amount' => $refund->amount()->format()]))
                        ->send();
                } catch (\Throwable $exception) {
                    Notification::make()
                        ->danger()
                        ->title($exception->getMessage())
                        ->send();
                }
            });
    }

    /**
     * A receipt is issued per payment, so an invoice with several payments gets
     * one receipt each. Issuing is idempotent: an existing receipt is returned.
     */
    private static function issueReceiptAction(): Action
    {
        return Action::make('issueReceipt')
            ->label(__('finance.receipt.issue'))
            ->icon('heroicon-o-document-text')
            ->visible(fn (Invoice $record): bool => $record->payments()->exists()
                && auth()->user()?->can('issueReceipt', $record) === true)
            ->action(function (Invoice $record): void {
                Gate::authorize('issueReceipt', $record);

                try {
                    $finance = app(FinanceService::class);

                    $numbers = $record->payments()->get()
                        ->map(fn (Payment $payment): string => $finance->issueReceiptFor($payment)->number)
                        ->implode(', ');

                    Notification::make()
                        ->success()
                        ->title(__('finance.receipt.issued', ['number' => $numbers]))
                        ->send();
                } catch (\Throwable $exception) {
                    Notification::make()
                        ->danger()
                        ->title($exception->getMessage())
                        ->send();
                }
            });
    }

    private static function voidAction(): Action
    {
        return Action::make('void')
            ->label(__('finance.invoice.void'))
            ->icon('heroicon-o-no-symbol')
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

                // Voiding an invoice that has taken money would strand the payment.
                if ($record->payments()->exists()) {
                    Notification::make()
                        ->danger()
                        ->title(__('finance.invoice.cannot_void_with_payments'))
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
