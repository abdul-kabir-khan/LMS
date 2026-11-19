<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Filament\Resources\Applications\Tables;

use App\Modules\Admissions\Enums\ApplicationStatus;
use App\Modules\Admissions\Filament\Resources\Applications\Actions\IssueOfferAction;
use App\Modules\Admissions\Filament\Resources\Applications\Actions\RecordDecisionAction;
use App\Modules\Admissions\Models\Application;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Actions\ViewAction;

class ApplicationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('applicant.full_name')
                    ->label(__('admissions.application.applicant'))
                    ->state(fn (Application $record): string => $record->applicant?->fullName() ?? '')
                    ->searchable(['first_name', 'last_name'])
                    ->sortable(),

                TextColumn::make('applicantUser.email')
                    ->label(__('admissions.application.email'))
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('course.name')
                    ->label(__('admissions.application.course'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('submitted_at')
                    ->label(__('admissions.application.submitted_on'))
                    ->dateTime()
                    ->sortable(),

                TextColumn::make('documents_count')
                    ->label(__('admissions.application.documents'))
                    ->counts('documents')
                    ->alignEnd(),

                TextColumn::make('status')
                    ->label(__('admissions.application.status_label'))
                    ->badge()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('admissions.application.status_label'))
                    ->options(ApplicationStatus::class)
                    ->multiple()
                    // The queue opens on what still needs a decision; officers
                    // widen it to look at decided applications and offers.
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
