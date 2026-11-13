<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Batches\Schemas;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Rules\CourseInBranch;
use App\Modules\Platform\Support\BranchContext;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

class BatchForm
{
    public static function configure(Schema $schema): Schema
    {
        // A batch code is unique per branch, so the rule is scoped to it — the
        // same code may be used by another campus.
        $branchId = app(BranchContext::class)->id() ?? auth()->user()?->getAttribute('branch_id');

        return $schema
            ->components([
                Section::make(__('academics.batch.label'))
                    ->columns(2)
                    ->schema([
                        Select::make('course_id')
                            ->label(__('academics.batch.course'))
                            ->relationship(
                                'course',
                                'name',
                                // Only this branch's catalog can be scheduled.
                                modifyQueryUsing: fn ($query) => $query->when(
                                    app(BranchContext::class)->id(),
                                    fn ($query, int $branchId) => $query->where('branch_id', $branchId),
                                ),
                            )
                            ->searchable()
                            ->preload()
                            ->required()
                            // The options are filtered, but a tampered payload can
                            // post any id; the rule rejects a course outside the branch.
                            ->rules([CourseInBranch::forCurrentContext()]),

                        TextInput::make('code')
                            ->label(__('academics.batch.code'))
                            ->required()
                            ->maxLength(30)
                            ->dehydrateStateUsing(fn (?string $state): ?string => $state === null
                                ? null
                                : Str::upper(trim($state)))
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule) => $rule->when(
                                    $branchId !== null,
                                    fn (Unique $rule) => $rule->where('branch_id', $branchId),
                                ),
                            )
                            ->validationMessages(['unique' => __('academics.batch.code_taken')])
                            ->helperText(__('academics.batch.code_hint')),

                        DatePicker::make('start_date')
                            ->label(__('academics.batch.start_date'))
                            ->required()
                            ->native(false),

                        TextInput::make('capacity')
                            ->label(__('academics.batch.capacity'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(500)
                            ->default(20),

                        Select::make('mode')
                            ->label(__('academics.batch.mode'))
                            ->options(CourseMode::class)
                            ->default(CourseMode::Physical)
                            ->required(),

                        Select::make('instructor_id')
                            ->label(__('academics.batch.instructor'))
                            ->relationship('instructor', 'name')
                            ->searchable()
                            ->preload()
                            ->placeholder(__('academics.batch.no_instructor')),

                        TextInput::make('room')
                            ->label(__('academics.batch.room'))
                            ->maxLength(60),

                        Select::make('status')
                            ->label(__('academics.batch.status'))
                            ->options(BatchStatus::class)
                            ->default(BatchStatus::Planned)
                            ->required(),
                    ]),
            ]);
    }
}
