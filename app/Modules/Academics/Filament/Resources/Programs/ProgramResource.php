<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Programs;

use App\Modules\Academics\Filament\Resources\Programs\Pages\CreateProgram;
use App\Modules\Academics\Filament\Resources\Programs\Pages\EditProgram;
use App\Modules\Academics\Filament\Resources\Programs\Pages\ListPrograms;
use App\Modules\Academics\Filament\Resources\Programs\Schemas\ProgramForm;
use App\Modules\Academics\Filament\Resources\Programs\Tables\ProgramsTable;
use App\Modules\Academics\Models\Program;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ProgramResource extends Resource
{
    protected static ?string $model = Program::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 10;

    public static function getNavigationGroup(): ?string
    {
        return 'Academics';
    }

    public static function getModelLabel(): string
    {
        return __('academics.program.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('academics.program.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return ProgramForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProgramsTable::configure($table);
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
            'index' => ListPrograms::route('/'),
            'create' => CreateProgram::route('/create'),
            'edit' => EditProgram::route('/{record}/edit'),
        ];
    }
}
