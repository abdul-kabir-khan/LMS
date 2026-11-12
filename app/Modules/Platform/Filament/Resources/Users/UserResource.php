<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Resources\Users;

use App\Modules\Platform\Filament\Resources\Users\Pages\CreateUser;
use App\Modules\Platform\Filament\Resources\Users\Pages\EditUser;
use App\Modules\Platform\Filament\Resources\Users\Pages\ListUsers;
use App\Modules\Platform\Filament\Resources\Users\Schemas\UserForm;
use App\Modules\Platform\Filament\Resources\Users\Tables\UsersTable;
use App\Modules\Platform\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationGroup(): ?string
    {
        return 'People';
    }

    public static function getModelLabel(): string
    {
        return __('platform.user.label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('platform.user.plural');
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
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
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
