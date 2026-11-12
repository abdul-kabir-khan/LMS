<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Resources\Branches;

use App\Modules\Platform\Filament\Resources\Branches\Pages\CreateBranch;
use App\Modules\Platform\Filament\Resources\Branches\Pages\EditBranch;
use App\Modules\Platform\Filament\Resources\Branches\Pages\ListBranches;
use App\Modules\Platform\Filament\Resources\Branches\Schemas\BranchForm;
use App\Modules\Platform\Filament\Resources\Branches\Tables\BranchesTable;
use App\Modules\Platform\Models\Branch;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class BranchResource extends Resource
{
    protected static ?string $model = Branch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return 'Institute';
    }

    public static function getModelLabel(): string
    {
        return __('platform.branch.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('platform.branch.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return BranchForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BranchesTable::configure($table);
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
            'index' => ListBranches::route('/'),
            'create' => CreateBranch::route('/create'),
            'edit' => EditBranch::route('/{record}/edit'),
        ];
    }
}
