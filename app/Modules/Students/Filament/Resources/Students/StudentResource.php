<?php

declare(strict_types=1);

namespace App\Modules\Students\Filament\Resources\Students;

use App\Modules\Students\Filament\Resources\Students\Pages\CreateStudent;
use App\Modules\Students\Filament\Resources\Students\Pages\EditStudent;
use App\Modules\Students\Filament\Resources\Students\Pages\ListStudents;
use App\Modules\Students\Filament\Resources\Students\RelationManagers\DocumentsRelationManager;
use App\Modules\Students\Filament\Resources\Students\RelationManagers\GuardiansRelationManager;
use App\Modules\Students\Filament\Resources\Students\Schemas\StudentForm;
use App\Modules\Students\Filament\Resources\Students\Tables\StudentsTable;
use App\Modules\Students\Models\Student;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class StudentResource extends Resource
{
    protected static ?string $model = Student::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'student_no';

    protected static ?int $navigationSort = 10;

    public static function getNavigationGroup(): ?string
    {
        return 'People';
    }

    public static function getModelLabel(): string
    {
        return __('academics.student.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('academics.student.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return StudentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StudentsTable::configure($table);
    }

    /** @return array<int, mixed> */
    public static function getRelations(): array
    {
        return [
            GuardiansRelationManager::class,
            DocumentsRelationManager::class,
        ];
    }

    /** @return array<string, mixed> */
    public static function getPages(): array
    {
        return [
            'index' => ListStudents::route('/'),
            'create' => CreateStudent::route('/create'),
            'edit' => EditStudent::route('/{record}/edit'),
        ];
    }
}
