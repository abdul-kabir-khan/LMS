<?php

declare(strict_types=1);

namespace App\Modules\Platform\Filament\Resources\Users\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('platform.user.name'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('email')
                    ->label(__('platform.user.email'))
                    ->searchable()
                    ->copyable(),

                TextColumn::make('branch.name')
                    ->label(__('platform.branch.label'))
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('roles.name')
                    ->label(__('platform.user.roles'))
                    ->badge()
                    ->separator(','),

                TextColumn::make('status')
                    ->label(__('platform.user.status'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'suspended' => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('last_login_at')
                    ->label(__('platform.user.last_login'))
                    ->dateTime()
                    ->placeholder(__('platform.never'))
                    ->sortable()
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->label(__('platform.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('platform.user.status'))
                    ->options([
                        'active' => __('platform.user.status_active'),
                        'suspended' => __('platform.user.status_suspended'),
                        'inactive' => __('platform.user.status_inactive'),
                    ]),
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
