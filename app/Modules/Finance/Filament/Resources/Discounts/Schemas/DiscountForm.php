<?php

declare(strict_types=1);

namespace App\Modules\Finance\Filament\Resources\Discounts\Schemas;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Finance\Enums\DiscountType;
use App\Support\Money;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;

class DiscountForm
{
    public static function configure(Schema $schema, ?int $enrollmentId = null): Schema
    {
        return $schema->components(self::components($enrollmentId));
    }

    /**
     * Component definitions for the discount request form (create action + edit page).
     *
     * @return array<int, Component>
     */
    public static function components(?int $enrollmentId = null): array
    {
        return [
            Select::make('enrollment_id')
                ->label(__('finance.discount.enrollment'))
                ->options(fn (): array => self::enrollmentOptions($enrollmentId))
                ->searchable()
                ->required()
                ->disabled($enrollmentId !== null)
                ->default($enrollmentId),

            Select::make('type')
                ->label(__('finance.discount.type'))
                ->options(DiscountType::class)
                ->required(),

            TextInput::make('value_paisa')
                ->label(fn (array $state): string => self::valueLabel($state['type'] ?? null))
                ->numeric()
                ->required()
                ->minValue(1)
                ->mask(RawJs::make('$money($input, \'.\', \',\', 2)'))
                ->formatStateUsing(fn (int $state): string => Money::fromPaisa($state)->toDecimalString())
                ->dehydrateStateUsing(fn (string|int|float|null $state): int => $state === null || $state === ''
                    ? 0
                    : Money::fromRupees((string) $state)->toPaisa())
                ->helperText(__('finance.discount.value_hint')),

            Textarea::make('reason')
                ->label(__('finance.discount.reason'))
                ->rows(3)
                ->required()
                ->maxLength(500),
        ];
    }

    private static function valueLabel(?string $type): string
    {
        return match ($type) {
            DiscountType::Percent->value => __('finance.discount.percent_value'),
            default => __('finance.discount.fixed_value'),
        };
    }

    /** @return array<int, string> */
    private static function enrollmentOptions(?int $enrollmentId): array
    {
        $branchId = auth()->user()?->branch_id;

        $query = Enrollment::query()
            ->whereDoesntHave('invoice')
            ->orderBy('id');

        if ($branchId !== null && ! auth()->user()?->isSuperAdmin()) {
            $query->where('branch_id', $branchId);
        }

        if ($enrollmentId !== null) {
            $query->where('id', $enrollmentId);
        }

        return $query
            ->with('student', 'batch')
            ->get()
            ->mapWithKeys(fn (Enrollment $enrollment): array => [
                $enrollment->id => $enrollment->student?->student_no.' — '.$enrollment->student?->fullName().' ('.$enrollment->batch?->code.')',
            ])
            ->all();
    }
}
