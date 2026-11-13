<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Batches\Tables;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Platform\Filament\Actions\MoveToBranchAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class BatchesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('academics.batch.code'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('course.name')
                    ->label(__('academics.batch.course'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('start_date')
                    ->label(__('academics.batch.start_date'))
                    ->date()
                    ->sortable(),

                TextColumn::make('mode')
                    ->label(__('academics.batch.mode'))
                    ->badge(),

                TextColumn::make('instructor.name')
                    ->label(__('academics.batch.instructor'))
                    ->placeholder(__('academics.batch.no_instructor'))
                    ->toggleable(),

                TextColumn::make('timetable_sessions_count')
                    ->label(__('academics.batch.sessions_count'))
                    ->counts('timetableSessions')
                    ->alignEnd(),

                TextColumn::make('capacity')
                    ->label(__('academics.batch.capacity'))
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('status')
                    ->label(__('academics.batch.status'))
                    ->badge()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('academics.batch.status'))
                    ->options(BatchStatus::class),

                SelectFilter::make('course_id')
                    ->label(__('academics.batch.course'))
                    ->relationship('course', 'name')
                    ->searchable()
                    ->preload(),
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
            ->defaultSort('start_date', 'desc');
    }
}
