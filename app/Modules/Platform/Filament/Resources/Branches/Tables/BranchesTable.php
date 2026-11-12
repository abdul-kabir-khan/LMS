<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Resources\Branches\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class BranchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('platform.branch.code'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name')
                    ->label(__('platform.branch.name'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('phone')
                    ->label(__('platform.branch.phone'))
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('timezone')
                    ->label(__('platform.branch.timezone'))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('users_count')
                    ->label(__('platform.branch.users_count'))
                    ->counts('users')
                    ->alignEnd(),

                ToggleColumn::make('is_active')
                    ->label(__('platform.branch.is_active')),

                TextColumn::make('created_at')
                    ->label(__('platform.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('platform.branch.is_active')),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
    }
}
