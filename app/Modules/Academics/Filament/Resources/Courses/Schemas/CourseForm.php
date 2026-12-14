<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\Courses\Schemas;

use App\Modules\Academics\Enums\CourseMode;
use App\Modules\Platform\Support\BranchContext;
use App\Modules\Platform\Support\LaunchBranch;
use App\Support\Money;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

class CourseForm
{
    public static function configure(Schema $schema): Schema
    {
        // Codes and slugs are unique per branch, so the uniqueness rule must be
        // scoped to it — without the scope a second branch could not reuse a code.
        $branchId = app(BranchContext::class)->id() ?? auth()->user()?->getAttribute('branch_id');

        return $schema
            ->components([
                Section::make(__('academics.course.label'))
                    ->columns(2)
                    ->schema([
                        Select::make('program_id')
                            ->label(__('academics.course.program'))
                            ->relationship('program', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),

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

                        TextInput::make('code')
                            ->label(__('academics.course.code'))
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
                            ->validationMessages(['unique' => __('academics.course.code_taken')])
                            ->helperText(__('academics.course.code_hint')),

                        TextInput::make('name')
                            ->label(__('academics.course.name'))
                            ->required()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (string $operation, ?string $state, callable $set): void {
                                if ($operation === 'create') {
                                    $set('slug', Str::slug((string) $state));
                                }
                            }),

                        TextInput::make('slug')
                            ->label(__('academics.course.slug'))
                            ->maxLength(255)
                            ->unique(
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule) => $rule->when(
                                    $branchId !== null,
                                    fn (Unique $rule) => $rule->where('branch_id', $branchId),
                                ),
                            )
                            ->validationMessages(['unique' => __('academics.course.slug_taken')])
                            ->helperText(__('academics.course.slug_hint')),

                        TextInput::make('level')
                            ->label(__('academics.course.level'))
                            ->maxLength(30),

                        Select::make('mode')
                            ->label(__('academics.course.mode'))
                            ->options(CourseMode::class)
                            ->default(CourseMode::Physical)
                            ->required(),

                        TextInput::make('duration_weeks')
                            ->label(__('academics.course.duration_weeks'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(260)
                            ->default(12),

                        TextInput::make('sessions_count')
                            ->label(__('academics.course.sessions_count'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue(520)
                            ->default(24),
                    ]),

                Section::make()
                    ->columns(2)
                    ->schema([
                        // Money enters as rupees and is stored as integer paisa (ADR-011).
                        TextInput::make('fee_total_paisa')
                            ->label(__('academics.course.fee_total'))
                            ->numeric()
                            ->mask(RawJs::make('$money($input, \'.\', \',\', 2)'))
                            ->formatStateUsing(fn (?int $state): ?string => $state === null
                                ? null
                                : Money::fromPaisa($state)->toDecimalString())
                            ->dehydrateStateUsing(fn (string|int|float|null $state): int => $state === null || $state === ''
                                ? 0
                                : Money::fromRupees((string) $state)->toPaisa())
                            ->helperText(__('academics.course.fee_total_hint')),

                        Toggle::make('independent_review')
                            ->label(__('assessment.review')),

                        Toggle::make('is_published')
                            ->label(__('academics.course.is_published'))
                            ->helperText(__('academics.course.is_published_hint')),
                    ]),

                Textarea::make('syllabus')
                    ->label(__('academics.course.syllabus'))
                    ->rows(6)
                    ->columnSpanFull(),
            ]);
    }
}
