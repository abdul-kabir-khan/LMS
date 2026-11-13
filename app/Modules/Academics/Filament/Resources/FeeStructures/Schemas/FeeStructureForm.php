<?php

declare(strict_types=1);

namespace App\Modules\Academics\Filament\Resources\FeeStructures\Schemas;

use App\Modules\Academics\Rules\CourseInBranch;
use App\Modules\Platform\Support\BranchContext;
use App\Support\Money;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class FeeStructureForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('course_id')
                    ->label(__('academics.fee_structure.course'))
                    ->relationship(
                        'course',
                        'name',
                        // Only this branch's courses are offered as options.
                        modifyQueryUsing: fn ($query) => $query->when(
                            app(BranchContext::class)->id(),
                            fn ($query, int $branchId) => $query->where('branch_id', $branchId),
                        ),
                    )
                    ->searchable()
                    ->preload()
                    ->required()
                    ->rules([CourseInBranch::forCurrentContext()]),

                DatePicker::make('effective_from')
                    ->label(__('academics.fee_structure.effective_from'))
                    ->required()
                    ->default(now()->toDateString())
                    ->native(false),

                Repeater::make('components')
                    ->label(__('academics.fee_structure.components'))
                    ->addActionLabel(__('academics.fee_structure.component_name'))
                    ->minItems(1)
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->label(__('academics.fee_structure.component_name'))
                            ->required()
                            ->maxLength(60),

                        // Rupees in the form, paisa on the model (ADR-011).
                        TextInput::make('amount')
                            ->label(__('academics.fee_structure.component_amount'))
                            ->numeric()
                            ->required()
                            ->minValue(0)
                            ->formatStateUsing(fn (int|string|null $state): ?string => $state === null || $state === ''
                                ? null
                                : Money::fromPaisa((int) $state)->toDecimalString())
                            ->dehydrateStateUsing(fn (string|int|float|null $state): int => $state === null || $state === ''
                                ? 0
                                : Money::fromRupees((string) $state)->toPaisa()),
                    ]),
            ]);
    }
}
