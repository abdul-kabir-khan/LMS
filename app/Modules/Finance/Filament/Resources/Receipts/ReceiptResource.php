<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Receipts;

use App\Modules\Finance\Filament\Resources\Receipts\Pages\ListReceipts;
use App\Modules\Finance\Filament\Resources\Receipts\Tables\ReceiptsTable;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Platform\Support\BranchContext;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Receipts are documents, not records staff edit: the page lists what has been
 * issued and hands out a signed link to each PDF.
 */
class ReceiptResource extends Resource
{
    protected static ?string $model = Receipt::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 20;

    public static function getNavigationGroup(): ?string
    {
        return 'Finance';
    }

    public static function getModelLabel(): string
    {
        return __('finance.receipt.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('finance.receipt.plural');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['payment.invoice.enrollment.student', 'branch']);

        $branchId = app(BranchContext::class)->id();
        $isSuperAdmin = auth()->user()?->isSuperAdmin() ?? false;

        if ($branchId !== null && ! $isSuperAdmin) {
            $query->where('branch_id', $branchId);
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return ReceiptsTable::configure($table);
    }

    /** @return array<string, mixed> */
    public static function getPages(): array
    {
        return [
            'index' => ListReceipts::route('/'),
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

    public static function canEdit(Model $record): bool
    {
        return false;
    }
}
