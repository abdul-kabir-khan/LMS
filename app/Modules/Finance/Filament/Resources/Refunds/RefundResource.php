<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Refunds;

use App\Modules\Finance\Filament\Resources\Refunds\Pages\ListRefunds;
use App\Modules\Finance\Filament\Resources\Refunds\Tables\RefundsTable;
use App\Modules\Finance\Models\Refund;
use App\Modules\Platform\Support\BranchContext;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Refunds are requests, not records staff create or edit: this page lists them
 * and offers the approve/reject decision to the second person (FR-FIN-08).
 */
class RefundResource extends Resource
{
    protected static ?string $model = Refund::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static ?int $navigationSort = 15;

    public static function getNavigationGroup(): ?string
    {
        return 'Finance';
    }

    public static function getModelLabel(): string
    {
        return __('finance.refund.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('finance.refund.plural');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['payment.invoice.enrollment.student', 'requester', 'approver', 'branch']);

        $branchId = app(BranchContext::class)->id();
        $isSuperAdmin = auth()->user()?->isSuperAdmin() ?? false;

        if ($branchId !== null && ! $isSuperAdmin) {
            $query->where('branch_id', $branchId);
        }

        return $query;
    }

    public static function table(Table $table): Table
    {
        return RefundsTable::configure($table);
    }

    /** @return array<string, mixed> */
    public static function getPages(): array
    {
        return [
            'index' => ListRefunds::route('/'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
