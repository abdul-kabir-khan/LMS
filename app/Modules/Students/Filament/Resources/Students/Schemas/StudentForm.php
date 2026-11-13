<?php

declare(strict_types=1);

namespace App\Modules\Students\Filament\Resources\Students\Schemas;

use App\Modules\Platform\Support\LaunchBranch;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StudentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('academics.student.identity'))
                    ->columns(2)
                    ->schema([
                        // A branch admin's branch comes from context; a super
                        // administrator has none, so they must choose one here.
                        Select::make('branch_id')
                            ->label(__('platform.branch.label'))
                            ->relationship('branch', 'name')
                            ->searchable()
                            ->preload()
                            ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
                            ->required(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
                            ->default(fn (): int => app(LaunchBranch::class)->current()->id)
                            ->helperText(__('platform.branch.choose_hint')),

                        TextInput::make('first_name')
                            ->label(__('academics.student.first_name'))
                            ->required()
                            ->maxLength(100),

                        TextInput::make('last_name')
                            ->label(__('academics.student.last_name'))
                            ->required()
                            ->maxLength(100),

                        DatePicker::make('dob')
                            ->label(__('academics.student.dob'))
                            ->maxDate(now()->subYears(5))
                            ->native(false),

                        Select::make('gender')
                            ->label(__('academics.student.gender'))
                            ->options([
                                'male' => __('academics.gender.male'),
                                'female' => __('academics.gender.female'),
                                'other' => __('academics.gender.other'),
                            ]),

                        TextInput::make('phone')
                            ->label(__('academics.student.phone'))
                            ->tel()
                            ->maxLength(20),

                        TextInput::make('email')
                            ->label(__('academics.student.email'))
                            ->email()
                            ->maxLength(255),

                        TextInput::make('cnic')
                            ->label(__('academics.student.cnic'))
                            ->maxLength(20),

                        DatePicker::make('admitted_at')
                            ->label(__('academics.student.admitted_at'))
                            ->default(now()->toDateString())
                            ->native(false),

                        Textarea::make('address')
                            ->label(__('academics.student.address'))
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),

                Section::make()
                    ->columns(2)
                    ->schema([
                        TextInput::make('student_no')
                            ->label(__('academics.student.student_no'))
                            ->disabled()
                            ->dehydrated(false)
                            ->helperText(__('academics.student.student_no_hint')),

                        // Only moves the lifecycle allows are offered, so an
                        // impossible status change cannot be picked.
                        Select::make('status')
                            ->label(__('academics.student.status'))
                            ->options(fn (?Student $record): array => StudentStatus::optionsFrom($record?->status))
                            ->default(StudentStatus::Active)
                            ->required(),
                    ]),
            ]);
    }
}
