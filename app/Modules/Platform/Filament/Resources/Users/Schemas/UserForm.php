<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Resources\Users\Schemas;

use App\Modules\Platform\Models\User;
use App\Modules\Platform\Rules\AssignableRoles;
use App\Modules\Platform\Support\RoleHierarchy;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        // Nobody may grant a role that ranks above their own (RoleHierarchy).
        // The options are filtered *and* the ids are validated server-side, so a
        // tampered payload cannot attach a role the select never offered.
        $actor = Auth::user();
        $grantableRoles = $actor instanceof User
            ? app(RoleHierarchy::class)->grantableNames($actor)
            : [];

        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('platform.user.name'))
                    ->required()
                    ->maxLength(255),

                TextInput::make('email')
                    ->label(__('platform.user.email'))
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),

                /*
                 * Only super administrators choose a branch. For everyone else the
                 * BelongsToBranch trait fills it from the request context, so the
                 * field is hidden rather than merely disabled (a hidden field cannot
                 * be tampered with).
                 */
                Select::make('branch_id')
                    ->label(__('platform.branch.label'))
                    ->relationship('branch', 'name')
                    ->searchable()
                    ->preload()
                    ->required()
                    ->visible(fn (): bool => (bool) Auth::user()?->isSuperAdmin())
                    ->helperText(__('platform.user.branch_hint')),

                Select::make('status')
                    ->label(__('platform.user.status'))
                    ->options([
                        'active' => __('platform.user.status_active'),
                        'suspended' => __('platform.user.status_suspended'),
                        'inactive' => __('platform.user.status_inactive'),
                    ])
                    ->default('active')
                    ->required(),

                Select::make('roles')
                    ->label(__('platform.user.roles'))
                    ->relationship(
                        'roles',
                        'name',
                        modifyQueryUsing: fn ($query) => $query->whereIn('name', $grantableRoles),
                    )
                    ->multiple()
                    ->preload()
                    ->searchable()
                    ->required()
                    ->visible(fn (): bool => (bool) Auth::user()?->can('platform.role.manage'))
                    ->rules($grantableRoles === [] ? [] : [new AssignableRoles($grantableRoles)])
                    ->helperText(__('platform.user.roles_hint')),

                TextInput::make('password')
                    ->label(__('platform.user.password'))
                    ->password()
                    ->revealable()
                    ->minLength(10)
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->helperText(__('platform.user.password_hint')),

                TextInput::make('locale')
                    ->label(__('platform.user.locale'))
                    ->default('en')
                    ->maxLength(10)
                    ->visible(fn (): bool => (bool) Auth::user()?->isSuperAdmin()),
            ]);
    }
}
