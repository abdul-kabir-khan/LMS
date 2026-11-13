<?php

declare(strict_types=1);

namespace App\Modules\Students\Filament\Resources\Students\Tables;

use App\Modules\Platform\Filament\Actions\MoveToBranchAction;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('student_no')
                    ->label(__('academics.student.student_no'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('first_name')
                    ->label(__('academics.student.full_name'))
                    ->state(fn (Student $record): string => $record->fullName())
                    ->description(fn (Student $record): ?string => $record->phone)
                    ->searchable(['first_name', 'last_name'])
                    ->sortable(),

                TextColumn::make('phone')
                    ->label(__('academics.student.phone'))
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('status')
                    ->label(__('academics.student.status'))
                    ->badge()
                    ->sortable(),

                TextColumn::make('enrollments_count')
                    ->label(__('academics.student.enrollments_count'))
                    ->counts('enrollments')
                    ->alignEnd(),

                TextColumn::make('admitted_at')
                    ->label(__('academics.student.admitted_at'))
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('academics.student.status'))
                    ->options(StudentStatus::class),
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
            ->defaultSort('student_no');
    }
}
