<?php

declare(strict_types=1);

namespace Database\Factories\Modules\Finance\Models;

use App\Modules\Finance\Enums\InstallmentStatus;
use App\Modules\Finance\Models\Installment;
use App\Modules\Finance\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Installment> */
class InstallmentFactory extends Factory
{
    protected $model = Installment::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'invoice_id' => Invoice::factory(),
            'sequence' => 1,
            'due_date' => now()->addDays(30)->toDateString(),
            'amount_paisa' => fake()->numberBetween(10_000, 100_000) * 100,
            'paid_paisa' => 0,
            'status' => InstallmentStatus::Pending,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes): array => [
            'paid_paisa' => $attributes['amount_paisa'],
            'status' => InstallmentStatus::Paid,
        ]);
    }

    public function overdue(): static
    {
        return $this->state(fn (): array => [
            'due_date' => now()->subDays(10)->toDateString(),
        ]);
    }
}
