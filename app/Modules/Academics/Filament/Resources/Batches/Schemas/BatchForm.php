<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Batches\Schemas;

use App\Modules\Academics\Enums\BatchStatus;
use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Academics\Rules\CourseInBranch;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Platform\Support\LaunchBranch;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

class BatchForm
{
    public static function configure(Schema $schema): Schema
    {
        // A batch code is unique per branch, so the rule is scoped to it — the
        // same code may be used by another campus.
        $branchId = app(BranchContext::class)->id() ?? auth()->user()?->getAttribute('branch_id');

        // Only a super administrator picks the branch; everyone else's target is
        // their own, even if the payload carries a different branch_id.
        $targetBranch = fn (Get $get): ?int => (bool) auth()->user()?->isSuperAdmin()
            ? ($get('branch_id') !== null ? (int) $get('branch_id') : null)
            : app(BranchContext::class)->id();

        return $schema
            ->components([
                Section::make(__('academics.batch.label'))
                    ->columns(2)
                    ->schema([
                        // A branch admin's branch comes from context; a super
                        // administrator has none, so they must choose one here.
                        Select::make('branch_id')
                            ->label(__('platform.branch.label'))
                            ->relationship('branch', 'name')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
                            ->required(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
                            ->default(fn (): int => app(LaunchBranch::class)->current()->id)
                            ->helperText(__('platform.branch.choose_hint')),

                        Select::make('course_id')
                            ->label(__('academics.batch.course'))
                            ->relationship(
                                'course',
                                'name',
                                // Only the target branch's catalog can be scheduled.
                                modifyQueryUsing: fn (Builder $query, Get $get) => $query->when(
                                    $targetBranch($get),
                                    fn (Builder $query, int $branchId) => $query->where('branch_id', $branchId),
                                ),
                            )
                            ->searchable()
                            ->preload()
                            ->required()
                            // The options are filtered, but a tampered payload can
                            // post any id; the rule rejects a course outside the branch.
                            ->rules(fn (Get $get): array => [CourseInBranch::forBranch($targetBranch($get))]),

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
