<?php

declare(strict_types=1);

namespace Database\Factories\Modules\Finance\Models;

use App\Modules\Academics\Models\Enrollment;
use App\Modules\Finance\Enums\DiscountStatus;
use App\Modules\Finance\Enums\DiscountType;
use App\Modules\Finance\Models\Discount;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Discount> */
class DiscountFactory extends Factory
{
    protected $model = Discount::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $type = fake()->boolean ? DiscountType::Percent : DiscountType::Fixed;

        return [
            'enrollment_id' => Enrollment::factory(),
            'type' => $type,
            'value_paisa' => $type === DiscountType::Fixed
                ? fake()->numberBetween(5_000, 50_000) * 100
                : fake()->numberBetween(5, 30) * 100,
            'reason' => fake()->sentence(),
            'status' => DiscountStatus::Pending,
            'requested_by' => null,
            'approved_by' => null,
            'rejection_note' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => DiscountStatus::Approved,
        ]);
    }

    public function rejected(string $note = 'Not approved for this intake.'): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => DiscountStatus::Rejected,
            'rejection_note' => $note,
        ]);
    }
}
