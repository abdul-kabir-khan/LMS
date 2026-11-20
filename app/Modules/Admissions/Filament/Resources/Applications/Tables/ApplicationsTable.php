<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Filament\Resources\Applications\Tables;

use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Filament\Resources\Applications\Actions\IssueOfferAction;
use App\Modules\Admissions\Filament\Resources\Applications\Actions\RecordDecisionAction;
use App\Modules\Admissions\Models\Application;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ApplicationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('applicant.name')
                    ->label(__('admissions.application.name'))
                    ->state(fn (Application $record): string => $record->applicant->name),
                TextColumn::make('applicant.email')
                    ->label(__('admissions.application.email'))
                    ->state(fn (Application $record): string => $record->applicant->email),
                TextColumn::make('course.name')
                    ->label(__('admissions.application.course'))
                    ->state(fn (Application $record): string => $record->course->name),
                TextColumn::make('submitted_at')
                    ->label(__('admissions.application.submitted_at'))
                    ->dateTime(),
                TextColumn::make('documents_count')
                    ->label(__('admissions.application.documents'))
                    ->counts('documents')
                    ->alignEnd(),
                TextColumn::make('status')
                    ->label(__('admissions.application.status'))
                    ->badge()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admissions.application.status'))
                    ->options(ApplicationStatus::class)
                    ->multiple()
                    ->default([
                        ApplicationStatus::Submitted->value,
                        ApplicationStatus::UnderReview->value,
                    ]),
            ])
            ->recordActions([
                ViewAction::make(),
                RecordDecisionAction::make(),
                IssueOfferAction::make(),
            ])
            ->defaultSort('submitted_at');
    }
}
