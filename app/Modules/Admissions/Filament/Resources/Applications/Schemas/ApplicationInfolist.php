<?php

declare(strict_types=1);

namespace App\Modules\Admissions\Filament\Resources\Applications\Schemas;

use App\Modules\Admissions\Models\Application;
use App\Modules\Admissions\Models\ApplicationDocument;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\URL;

class ApplicationInfolist
{
    /**
     * The one place a review page is configured.
     *
     * What an officer needs in front of them to decide: who applied, for what,
     * the documents they attached, and — once an offer has been made — the offer
     * that must be answered.
     */
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('admissions.application.applicant'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('applicant.name')
                            ->label(__('admissions.application.applicant'))
                            ->state(fn (Application $record): string => $record->applicant->name)
                            ->weight('bold'),

                        TextEntry::make('applicant.email')
                            ->label(__('admissions.application.email'))
                            ->copyable(),

                        TextEntry::make('applicantProfile.phone')
                            ->label(__('admissions.application.phone'))
                            ->placeholder(__('admissions.application.not_provided')),

                        TextEntry::make('applicantProfile.cnic')
                            ->label(__('admissions.application.cnic'))
                            ->placeholder(__('admissions.application.not_provided')),

                        TextEntry::make('applicantProfile.city')
                            ->label(__('admissions.application.city'))
                            ->placeholder(__('admissions.application.not_provided')),

                        TextEntry::make('applicant.email_verified_at')
                            ->label(__('admissions.application.email_verified'))
                            ->dateTime(),
                    ]),

                Section::make(__('admissions.application.course_section'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('course.name')
                            ->label(__('admissions.application.course')),

                        TextEntry::make('status')
                            ->label(__('admissions.application.status_label'))
                            ->badge(),

                        TextEntry::make('submitted_at')
                            ->label(__('admissions.application.submitted_on'))
                            ->dateTime(),
                    ]),

                Section::make(__('admissions.application.documents_section'))
                    ->schema([
                        RepeatableEntry::make('documents')
                            ->hiddenLabel()
                            ->placeholder(__('admissions.application.documents_empty'))
                            ->columns(2)
                            ->schema([
                                TextEntry::make('document_type')
                                    ->label(__('admissions.application.document_type'))
                                    ->badge(),

                                TextEntry::make('file.original_name')
                                    ->label(__('admissions.application.file'))
                                    ->url(fn (ApplicationDocument $record): string => URL::temporarySignedRoute(
                                        'application-documents.download',
                                        now()->addMinutes(30),
                                        ['document' => $record->getKey()],
                                    ))
                                    ->openUrlInNewTab(),
                            ]),
                    ]),

                Section::make(__('admissions.application.decision_section'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('decision.decision')
                            ->label(__('admissions.decision.decision'))
                            ->badge(),

                        TextEntry::make('decision.reason_code')
                            ->label(__('admissions.application.reason')),

                        TextEntry::make('decision.decidedBy.name')
                            ->label(__('admissions.application.decided_by'))
                            ->placeholder(__('admissions.application.not_provided')),

                        TextEntry::make('decision.decided_at')
                            ->label(__('admissions.application.decided_at'))
                            ->dateTime(),

                        TextEntry::make('decision.notes')
                            ->label(__('admissions.decision.notes_applicant'))
                            ->placeholder(__('admissions.application.not_provided'))
                            ->columnSpanFull(),

                        // Staff-only: never emailed and never on the applicant's page.
                        TextEntry::make('decision.internal_notes')
                            ->label(__('admissions.decision.internal_notes'))
                            ->placeholder(__('admissions.application.not_provided'))
                            ->columnSpanFull(),
                    ]),

                Section::make(__('admissions.offer.section'))
                    ->columns(2)
                    ->visible(fn (Application $record): bool => $record->offer !== null)
                    ->schema([
                        TextEntry::make('offer.batch.code')
                            ->label(__('admissions.offer.batch')),

                        TextEntry::make('offer.batch.start_date')
                            ->label(__('admissions.offer.starts_on'))
                            ->date(),

                        TextEntry::make('offer.expires_at')
                            ->label(__('admissions.offer.expires_on'))
                            ->dateTime(),

                        TextEntry::make('offer.seat_held')
                            ->label(__('admissions.offer.seat'))
                            ->badge()
                            ->formatStateUsing(fn (bool $state): string => $state
                                ? __('admissions.offer.seat_held')
                                : __('admissions.offer.seat_released'))
                            ->color(fn (bool $state): string => $state ? 'warning' : 'gray'),

                        TextEntry::make('offer.accepted_at')
                            ->label(__('admissions.offer.accepted_on'))
                            ->dateTime()
                            ->placeholder(__('admissions.application.not_provided')),

                        TextEntry::make('offer.declined_at')
                            ->label(__('admissions.offer.declined_on'))
                            ->dateTime()
                            ->placeholder(__('admissions.application.not_provided')),
                    ]),
            ]);
    }
}
