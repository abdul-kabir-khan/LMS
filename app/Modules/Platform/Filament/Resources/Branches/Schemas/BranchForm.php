<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Resources\Branches\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class BranchForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label(__('platform.branch.code'))
                    ->required()
                    ->maxLength(20)
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (?string $state): ?string => $state === null
                        ? null
                        : Str::upper(trim($state)))
                    ->helperText(__('platform.branch.code_hint')),

                TextInput::make('name')
                    ->label(__('platform.branch.name'))
                    ->required()
                    ->maxLength(255),

                Textarea::make('address')
                    ->label(__('platform.branch.address'))
                    ->rows(2)
                    ->columnSpanFull(),

                TextInput::make('phone')
                    ->label(__('platform.branch.phone'))
                    ->tel()
                    ->maxLength(30),

                TextInput::make('email')
                    ->label(__('platform.branch.email'))
                    ->email()
                    ->maxLength(255),

                TextInput::make('timezone')
                    ->label(__('platform.branch.timezone'))
                    ->required()
                    ->default('Asia/Karachi')
                    ->maxLength(64)
                    ->helperText(__('platform.branch.timezone_hint')),

                TextInput::make('currency')
                    ->label(__('platform.branch.currency'))
                    ->required()
                    ->default('PKR')
                    ->maxLength(3)
                    ->minLength(3),

                Toggle::make('is_active')
                    ->label(__('platform.branch.is_active'))
                    ->default(true)
                    ->helperText(__('platform.branch.is_active_hint')),
            ]);
    }
}
