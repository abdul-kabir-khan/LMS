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

/**
 * What an officer needs in front of them to decide: who applied, for what, the
 * documents they attached, and — once decided — the decision itself.
 */
class ApplicationInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('admissions.application.applicant'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('applicant.full_name')
                            ->label(__('admissions.application.applicant'))
                            ->state(fn (Application $record): string => $record->applicant?->fullName() ?? '')
                            ->weight('bold'),

                        TextEntry::make('applicantUser.email')
                            ->label(__('admissions.application.email'))
                            ->copyable(),

                        TextEntry::make('applicant.phone')
                            ->label(__('admissions.application.phone'))
                            ->placeholder(__('admissions.application.not_provided')),

                        TextEntry::make('applicant.cnic')
                            ->label(__('admissions.application.cnic'))
                            ->placeholder(__('admissions.application.not_provided')),

                        TextEntry::make('applicant.city')
                            ->label(__('admissions.application.city'))
                            ->placeholder(__('admissions.application.not_provided')),

                        TextEntry::make('applicantUser.email_verified_at')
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
                                    ->label(__('admissions.application.documents'))
                                    ->badge(),

                                TextEntry::make('file.original_name')
                                    ->label(__('admissions.application.file'))
                                    // A short-lived signed link: the bytes stay
                                    // private, and the link cannot be shared long.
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
                            ->label(__('admissions.application.notes'))
                            ->placeholder(__('admissions.application.not_provided'))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
