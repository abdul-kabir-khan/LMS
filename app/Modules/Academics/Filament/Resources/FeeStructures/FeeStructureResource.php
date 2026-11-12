<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\FeeStructures;

use App\Modules\Academics\Filament\Resources\FeeStructures\Pages\CreateFeeStructure;
use App\Modules\Academics\Filament\Resources\FeeStructures\Pages\ListFeeStructures;
use App\Modules\Academics\Filament\Resources\FeeStructures\Schemas\FeeStructureForm;
use App\Modules\Academics\Filament\Resources\FeeStructures\Tables\FeeStructuresTable;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Platform\Support\BranchContext;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Fee structures are append-only: there is no edit or delete page, because a
 * correction is a new version (ADR-013). The resource is branch-scoped through
 * the course it prices.
 */
class FeeStructureResource extends Resource
{
    protected static ?string $model = FeeStructure::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $recordTitleAttribute = 'version';

    protected static ?int $navigationSort = 30;

    public static function getNavigationGroup(): ?string
    {
        return 'Finance';
    }

    public static function getModelLabel(): string
    {
        return __('academics.fee_structure.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('academics.fee_structure.plural');
    }

    /** @return Builder<FeeStructure> */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<FeeStructure> $query */
        $query = parent::getEloquentQuery()->with('course');
        $branchId = app(BranchContext::class)->id();
        $isSuperAdmin = auth()->user()?->isSuperAdmin() ?? false;

        if ($branchId !== null && ! $isSuperAdmin) {
            $query->whereHas('course', fn (Builder $course) => $course->where('branch_id', $branchId));
        }

        return $query;
    }

    public static function form(Schema $schema): Schema
    {
        return FeeStructureForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FeeStructuresTable::configure($table);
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
            'index' => ListFeeStructures::route('/'),
            'create' => CreateFeeStructure::route('/create'),
        ];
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
