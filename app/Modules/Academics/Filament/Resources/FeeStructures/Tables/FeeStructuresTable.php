<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\FeeStructures\Tables;

use App\Support\Money;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class FeeStructuresTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('course.code')
                    ->label(__('academics.course.code'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('course.name')
                    ->label(__('academics.fee_structure.course'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('version')
                    ->label(__('academics.fee_structure.version'))
                    ->badge()
                    ->sortable(),

                TextColumn::make('total_paisa')
                    ->label(__('academics.fee_structure.total'))
                    ->formatStateUsing(fn (int $state): string => Money::fromPaisa($state)->format())
                    ->sortable()
                    ->alignEnd(),

                TextColumn::make('effective_from')
                    ->label(__('academics.fee_structure.effective_from'))
                    ->date()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('course_id')
                    ->label(__('academics.fee_structure.course'))
                    ->relationship('course', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->defaultSort('effective_from', 'desc');
    }
}
