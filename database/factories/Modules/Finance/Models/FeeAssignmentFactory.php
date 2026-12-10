<?php

declare(strict_types=1);

namespace Database\Factories\Modules\Finance\Models;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Academics\Models\FeeStructure;
use App\Modules\Finance\Models\FeeAssignment;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<FeeAssignment> */
class FeeAssignmentFactory extends Factory
{
    protected $model = FeeAssignment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $base = fake()->numberBetween(100_000, 500_000) * 100;
        $discount = fake()->boolean ? fake()->numberBetween(0, 50_000) * 100 : 0;

        return [
            'enrollment_id' => Enrollment::factory(),
            'fee_structure_id' => FeeStructure::factory(),
            'base_paisa' => $base,
            'discount_paisa' => $discount,
            'payable_paisa' => $base - $discount,
            'plan' => ['key' => 'full'],
        ];
    }

    public function withDiscount(int $paisa): static
    {
        return $this->state(fn (array $attributes): array => [
            'discount_paisa' => $paisa,
            'payable_paisa' => $attributes['base_paisa'] - $paisa,
        ]);
    }
}
