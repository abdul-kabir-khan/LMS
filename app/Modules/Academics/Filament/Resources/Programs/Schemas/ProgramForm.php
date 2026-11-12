<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Programs\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ProgramForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label(__('academics.program.code'))
                    ->required()
                    ->maxLength(30)
                    ->unique(ignoreRecord: true)
                    ->dehydrateStateUsing(fn (?string $state): ?string => $state === null
                        ? null
                        : Str::upper(trim($state)))
                    ->helperText(__('academics.program.code_hint')),

                TextInput::make('name')
                    ->label(__('academics.program.name'))
                    ->required()
                    ->maxLength(255),

                TextInput::make('duration_months')
                    ->label(__('academics.program.duration_months'))
                    ->required()
                    ->numeric()
                    ->integer()
                    ->minValue(1)
                    ->maxValue(72)
                    ->default(12),

                Textarea::make('description')
                    ->label(__('academics.program.description'))
                    ->rows(3)
                    ->columnSpanFull(),

                Toggle::make('is_active')
                    ->label(__('academics.program.is_active'))
                    ->default(true)
                    ->helperText(__('academics.program.is_active_hint')),
            ]);
    }
}
