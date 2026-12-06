<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Invoices;

use App\Modules\Finance\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Modules\Finance\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Modules\Finance\Filament\Resources\Invoices\RelationManagers\InstallmentsRelationManager;
use App\Modules\Finance\Filament\Resources\Invoices\Schemas\InvoiceForm;
use App\Modules\Finance\Filament\Resources\Invoices\Tables\InvoicesTable;
use App\Modules\Finance\Models\Invoice;
use App\Modules\Platform\Support\BranchContext;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 10;

    public static function getNavigationGroup(): ?string
    {
        return 'Finance';
    }

    public static function getModelLabel(): string
    {
        return __('finance.invoice.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('finance.invoice.plural');
    }

    public static function getEloquentQuery(): Builder
    {
        // The paid column reads this aggregate, so the table needs one query per
        // page rather than one per invoice.
        $query = parent::getEloquentQuery()
            ->withSum('payments', 'amount_paisa')
            // The next-due column reads the schedule, one query per page.
            ->with(['enrollment.student', 'branch', 'installments']);

        $branchId = app(BranchContext::class)->id();
        $isSuperAdmin = auth()->user()?->isSuperAdmin() ?? false;

        if ($branchId !== null && ! $isSuperAdmin) {
            $query->where('branch_id', $branchId);
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return InvoiceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return InvoicesTable::configure($table);
    }

    /** @return array<int, mixed> */
    public static function getRelations(): array
    {
        return [
            InstallmentsRelationManager::class,
        ];
    }

    /** @return array<string, mixed> */
    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
            'edit' => EditInvoice::route('/{record}/edit'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
