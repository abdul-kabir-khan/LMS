<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Invoices\Pages;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Finance\Actions\CreateInvoicingForEnrollmentAction;
use App\Modules\Finance\Enums\InvoiceStatus;
use App\Modules\Finance\Filament\Resources\Invoices\InvoiceResource;
use App\Modules\Finance\Models\Invoice;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListInvoices extends ListRecords
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('finance.invoice.issue'))
                ->visible(fn (): bool => auth()->user()?->can('finance.invoice.manage') === true)
                ->form(fn (): array => [
                    Select::make('enrollment_id')
                        ->label(__('finance.invoice.enrollment'))
                        ->options(fn (): array => $this->enrollmentsWithoutInvoice())
                        ->searchable()
                        ->required()
                        ->helperText(__('finance.invoice.enrollment_hint')),
                ])
                ->action(function (array $data): void {
                    /** @var Enrollment $enrollment */
                    $enrollment = Enrollment::withoutBranchScope(fn () => Enrollment::query()->findOrFail($data['enrollment_id']));

                    try {
                        $invoice = app(CreateInvoicingForEnrollmentAction::class)->handle($enrollment, issue: true);

                        Notification::make()
                            ->success()
                            ->title(__('finance.invoice.issued', ['number' => $invoice->number]))
                            ->send();
                    } catch (\Throwable $exception) {
                        Notification::make()
                            ->danger()
                            ->title($exception->getMessage())
                            ->send();
                    }
                }),

            Action::make('refreshEnrollmentList')
                ->label(__('finance.invoice.refresh_list'))
                ->action(fn () => $this->refresh()),
        ];
    }

    /**
     * Enrollments that have no issued/paid/void invoice yet, scoped to the actor's branch.
     *
     * @return array<int, string>
     */
    private function enrollmentsWithoutInvoice(): array
    {
        $branchId = auth()->user()?->branch_id;

        return Enrollment::query()
            ->when($branchId !== null && ! auth()->user()?->isSuperAdmin(), fn ($q) => $q->where('branch_id', $branchId))
            ->whereDoesntHave('invoice', fn ($q) => $q->whereIn('status', [InvoiceStatus::Issued->value, InvoiceStatus::Paid->value, InvoiceStatus::Void->value]))
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (Enrollment $enrollment): array => [
                $enrollment->id => $enrollment->student?->student_no.' — '.$enrollment->student?->fullName().' ('.$enrollment->batch?->code.')',
            ])
            ->all();
    }
}
