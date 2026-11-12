<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Courses;

use App\Modules\Academics\Filament\Resources\Courses\Pages\CreateCourse;
use App\Modules\Academics\Filament\Resources\Courses\Pages\EditCourse;
use App\Modules\Academics\Filament\Resources\Courses\Pages\ListCourses;
use App\Modules\Academics\Filament\Resources\Courses\Schemas\CourseForm;
use App\Modules\Academics\Filament\Resources\Courses\Tables\CoursesTable;
use App\Modules\Academics\Models\Course;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class CourseResource extends Resource
{
    protected static ?string $model = Course::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 20;

    public static function getNavigationGroup(): ?string
    {
        return 'Academics';
    }

    public static function getModelLabel(): string
    {
        return __('academics.course.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('academics.course.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return CourseForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CoursesTable::configure($table);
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
            'index' => ListCourses::route('/'),
            'create' => CreateCourse::route('/create'),
            'edit' => EditCourse::route('/{record}/edit'),
        ];
    }
}
