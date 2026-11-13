<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Courses\Tables;

use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Platform\Filament\Actions\MoveToBranchAction;
use App\Support\Money;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CoursesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('academics.course.code'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name')
                    ->label(__('academics.course.name'))
                    ->searchable()
                    ->sortable()
                    ->description(fn ($record): string => (string) $record->program?->name),

                TextColumn::make('mode')
                    ->label(__('academics.course.mode'))
                    ->badge()
                    ->sortable(),

                TextColumn::make('duration_weeks')
                    ->label(__('academics.course.duration_weeks'))
                    ->sortable()
                    ->alignEnd(),

                TextColumn::make('fee_total_paisa')
                    ->label(__('academics.course.fee_total'))
                    ->formatStateUsing(fn (int $state): string => Money::fromPaisa($state)->format())
                    ->sortable()
                    ->alignEnd(),

                ToggleColumn::make('is_published')
                    ->label(__('academics.course.is_published')),

                TextColumn::make('branch.name')
                    ->label(__('academics.course.branch'))
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('program_id')
                    ->label(__('academics.course.program'))
                    ->relationship('program', 'name')
                    ->searchable()
                    ->preload(),

                SelectFilter::make('mode')
                    ->label(__('academics.course.mode'))
                    ->options(CourseMode::class),

                TernaryFilter::make('is_published')
                    ->label(__('academics.course.is_published')),
            ])
            ->recordActions([
                EditAction::make(),
                MoveToBranchAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
    }
}
