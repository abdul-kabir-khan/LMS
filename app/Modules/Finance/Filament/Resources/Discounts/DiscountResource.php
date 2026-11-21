<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Discounts;

use App\Modules\Finance\Filament\Resources\Discounts\Pages\EditDiscount;
use App\Modules\Finance\Filament\Resources\Discounts\Pages\ListDiscounts;
use App\Modules\Finance\Filament\Resources\Discounts\Schemas\DiscountForm;
use App\Modules\Finance\Filament\Resources\Discounts\Tables\DiscountsTable;
use App\Modules\Finance\Models\Discount;
use App\Modules\Platform\Support\BranchContext;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DiscountResource extends Resource
{
    protected static ?string $model = Discount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $recordTitleAttribute = 'id';

    protected static ?int $navigationSort = 20;

    public static function getNavigationGroup(): ?string
    {
        return 'Finance';
    }

    public static function getModelLabel(): string
    {
        return __('finance.discount.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('finance.discount.plural');
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['enrollment.student', 'enrollment.batch', 'approver', 'requester']);

        $branchId = app(BranchContext::class)->id();
        $isSuperAdmin = auth()->user()?->isSuperAdmin() ?? false;

        if ($branchId !== null && ! $isSuperAdmin) {
            $query->whereHas('enrollment', fn ($q) => $q->where('branch_id', $branchId));
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return DiscountForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DiscountsTable::configure($table);
    }

    /** @return array<int, mixed> */
    public static function getRelations(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public static function getPages(): array
    {
        return [
            'index' => ListDiscounts::route('/'),
            'edit' => EditDiscount::route('/{record}/edit'),
        ];
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }
}
