<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Batches;

use App\Modules\Academics\Filament\Resources\Batches\Pages\CreateBatch;
use App\Modules\Academics\Filament\Resources\Batches\Pages\EditBatch;
use App\Modules\Academics\Filament\Resources\Batches\Pages\ListBatches;
use App\Modules\Academics\Filament\Resources\Batches\RelationManagers\EnrollmentsRelationManager;
use App\Modules\Academics\Filament\Resources\Batches\RelationManagers\TimetableSessionsRelationManager;
use App\Modules\Academics\Filament\Resources\Batches\Schemas\BatchForm;
use App\Modules\Academics\Filament\Resources\Batches\Tables\BatchesTable;
use App\Modules\Academics\Models\Batch;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class BatchResource extends Resource
{
    protected static ?string $model = Batch::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $recordTitleAttribute = 'code';

    protected static ?int $navigationSort = 40;

    public static function getNavigationGroup(): ?string
    {
        return 'Academics';
    }

    public static function getModelLabel(): string
    {
        return __('academics.batch.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('academics.batch.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return BatchForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BatchesTable::configure($table);
    }

    /** @return array<int, mixed> */
    public static function getRelations(): array
    {
        return [
            TimetableSessionsRelationManager::class,
            EnrollmentsRelationManager::class,
        ];
    }

    /** @return array<string, mixed> */
    public static function getPages(): array
    {
        return [
            'index' => ListBatches::route('/'),
            'create' => CreateBatch::route('/create'),
            'edit' => EditBatch::route('/{record}/edit'),
        ];
    }
}
