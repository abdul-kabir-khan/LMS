<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Programs\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class ProgramsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('academics.program.code'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name')
                    ->label(__('academics.program.name'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('duration_months')
                    ->label(__('academics.program.duration_months'))
                    ->sortable()
                    ->alignEnd(),

                TextColumn::make('courses_count')
                    ->label(__('academics.program.courses_count'))
                    ->counts('courses')
                    ->alignEnd(),

                ToggleColumn::make('is_active')
                    ->label(__('academics.program.is_active')),

                TextColumn::make('created_at')
                    ->label(__('platform.created_at'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('academics.program.is_active')),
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
